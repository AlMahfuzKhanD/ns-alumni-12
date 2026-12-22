<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CharityProject;
use App\Models\FinancialTransaction;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['draft', 'running', 'completed', 'cancelled'])],
            'type' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = CharityProject::query()->withCount('verifiedDonations');
        if (! $request->user()->can('edit-projects') && ! $request->user()->can('approve-projects')) {
            $query->whereIn('project_status', ['running', 'completed'])
                ->whereIn('visibility', $request->user()->hasRole('Committee Member') ? ['public', 'members', 'committee'] : ['public', 'members']);
        }

        return response()->json($query
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where(fn ($query) => $query->where('title', 'like', "%{$value}%")->orWhere('beneficiary_name', 'like', "%{$value}%")))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('project_status', $value))
            ->when($filters['type'] ?? null, fn ($query, $value) => $query->where('project_type', $value))
            ->orderByDesc('id')->paginate($filters['per_page'] ?? 20));
    }

    public function publicIndex(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(['running', 'completed'])]]);

        return response()->json(CharityProject::query()->where('visibility', 'public')
            ->whereIn('project_status', ['running', 'completed'])
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('project_status', $value))
            ->withCount('verifiedDonations')->orderByDesc('start_date')->paginate(12));
    }

    public function show(Request $request, CharityProject $project): JsonResponse
    {
        if (! $request->user()->can('edit-projects') && ! $request->user()->can('approve-projects')) {
            abort_unless(in_array($project->project_status, ['running', 'completed']) && ($project->visibility !== 'committee' || $request->user()->hasRole('Committee Member')), 403);
        }

        $data = $project->loadCount('verifiedDonations')->load('expenses')->toArray();
        if (! $request->user()->can('edit-projects') && ! $request->user()->can('approve-projects')) {
            unset($data['review_reason'], $data['submitted_at']);
            foreach ($data['expenses'] as &$expense) {
                unset($expense['proof_path']);
            }
        }

        return response()->json($data);
    }

    public function publicShow(string $slug): JsonResponse
    {
        $project = CharityProject::where('slug', $slug)->firstOrFail();
        abort_unless($project->visibility === 'public' && in_array($project->project_status, ['running', 'completed']), 404);

        $data = $project->loadCount('verifiedDonations')->load(['expenses' => fn ($query) => $query->select('id', 'project_id', 'amount', 'expense_date', 'description')])->toArray();
        $data['ledger_corrections'] = FinancialTransaction::where('project_id', $project->id)
            ->where('status', 'posted')->whereIn('transaction_type', ['adjustment', 'refund'])
            ->select('id', 'transaction_type', 'amount', 'direction', 'transaction_date')
            ->orderByDesc('id')->get();

        return response()->json($data);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateProject($request);
        $project = DB::transaction(function () use ($request, $data): CharityProject {
            $project = CharityProject::create([
                ...$data, 'project_code' => 'TEMP-'.Str::uuid(),
                'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(8)),
                'project_status' => 'draft', 'collected_amount' => 0, 'expense_amount' => 0,
                'created_by' => $request->user()->id,
            ]);
            $project->update(['project_code' => 'NS12-PRJ-'.str_pad((string) $project->id, 4, '0', STR_PAD_LEFT)]);
            RecordActivity::add($request, 'projects', 'created', null, ['project_id' => $project->id]);

            return $project;
        });

        return response()->json($project, 201);
    }

    public function update(Request $request, CharityProject $project): JsonResponse
    {
        abort_unless(in_array($project->project_status, ['draft', 'running']) && ! ($project->project_status === 'draft' && $project->submitted_at), 409);
        $data = $this->validateProject($request, $project);
        DB::transaction(function () use ($request, $project, $data): void {
            $before = $project->only(array_keys($data));
            $project->update($data);
            RecordActivity::add($request, 'projects', 'updated', $before, ['project_id' => $project->id, ...$data]);
        });

        return response()->json($project->fresh());
    }

    public function submit(Request $request, CharityProject $project): JsonResponse
    {
        abort_unless($project->project_status === 'draft' && ! $project->submitted_at, 409);
        abort_unless($request->user()->id === $project->created_by || $request->user()->can('approve-projects'), 403);
        $project->update(['submitted_at' => now(), 'review_reason' => null]);
        RecordActivity::add($request, 'projects', 'submitted', null, ['project_id' => $project->id]);

        return response()->json($project->fresh());
    }

    public function approve(Request $request, CharityProject $project): JsonResponse
    {
        abort_unless($project->project_status === 'draft' && $project->submitted_at, 409);
        $project->update(['project_status' => 'running', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        RecordActivity::add($request, 'projects', 'approved', null, ['project_id' => $project->id]);

        return response()->json($project->fresh());
    }

    public function reject(Request $request, CharityProject $project): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        abort_unless($project->project_status === 'draft' && $project->submitted_at, 409);
        $project->update(['submitted_at' => null, 'review_reason' => $data['reason']]);
        RecordActivity::add($request, 'projects', 'rejected', null, ['project_id' => $project->id, 'reason' => $data['reason']]);

        return response()->json($project->fresh());
    }

    public function complete(Request $request, CharityProject $project): JsonResponse
    {
        $data = $request->validate(['completion_report' => ['required', 'string', 'max:20000']]);
        DB::transaction(function () use ($request, $project, $data): void {
            $project = CharityProject::whereKey($project->id)->lockForUpdate()->firstOrFail();
            abort_unless($project->project_status === 'running', 409);
            abort_if($project->donations()->where('status', 'pending')->exists(), 409, 'Review pending donations before completing this project.');
            $project->update(['project_status' => 'completed', 'end_date' => today(), 'completion_report' => $data['completion_report']]);
            RecordActivity::add($request, 'projects', 'completed', null, ['project_id' => $project->id]);
        });

        return response()->json($project->fresh());
    }

    public function cancel(Request $request, CharityProject $project): JsonResponse
    {
        abort_unless($project->project_status === 'draft' && $project->collected_amount == 0 && $project->expense_amount == 0, 409, 'Only unfunded drafts can be cancelled.');
        $project->update(['project_status' => 'cancelled']);
        RecordActivity::add($request, 'projects', 'cancelled', null, ['project_id' => $project->id]);

        return response()->json($project->fresh());
    }

    public function archive(Request $request, CharityProject $project): JsonResponse
    {
        abort_unless(in_array($project->project_status, ['completed', 'cancelled']), 409);
        $project->delete();
        RecordActivity::add($request, 'projects', 'archived', null, ['project_id' => $project->id]);

        return response()->json(['message' => 'Project archived.']);
    }

    private function validateProject(Request $request, ?CharityProject $project = null): array
    {
        $required = $project ? 'sometimes' : 'required';
        $data = $request->validate([
            'title' => [$required, 'string', 'max:255'],
            'project_type' => [$required, 'string', 'max:100'],
            'beneficiary_name' => [$required, 'string', 'max:255'],
            'beneficiary_type' => [$required, Rule::in(['teacher', 'member', 'non_member', 'institution'])],
            'target_amount' => [$required, 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'short_description' => [$required, 'string', 'max:1000'],
            'full_description' => [$required, 'string', 'max:20000'],
            'start_date' => [$required, 'date'],
            'end_date' => ['nullable', 'date'],
            'visibility' => ['sometimes', Rule::in(['public', 'members', 'committee'])],
        ]);
        $start = $data['start_date'] ?? $project?->start_date?->toDateString();
        $end = array_key_exists('end_date', $data) ? $data['end_date'] : $project?->end_date?->toDateString();
        if ($start && $end && $end < $start) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
        }

        return $data;
    }
}
