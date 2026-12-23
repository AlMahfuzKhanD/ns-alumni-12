<?php

namespace App\Http\Controllers\Api;

use App\Actions\VerifyDonationAction;
use App\Http\Controllers\Controller;
use App\Models\CharityProject;
use App\Models\Donation;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DonationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:charity_projects,id'],
            'status' => ['nullable', Rule::in(['pending', 'verified', 'rejected'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = Donation::query()->with('project:id,title,project_code,slug');
        if (! $request->user()->can('manage-donations')) {
            $query->where('donor_member_id', $request->user()->member?->id ?? 0);
        }

        return response()->json($query
            ->when($filters['project_id'] ?? null, fn ($query, $value) => $query->where('project_id', $value))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->orderByDesc('id')->paginate($filters['per_page'] ?? 20));
    }

    public function show(Request $request, Donation $donation): JsonResponse
    {
        $this->authorizeView($request, $donation);

        return response()->json($donation->load('project:id,title,project_code,slug'));
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $project = CharityProject::where('slug', $slug)->firstOrFail();
        $data = $request->validate([
            'donor_name' => ['required', 'string', 'max:255'],
            'donor_phone' => ['required', 'regex:/^01[0-9]{9}$/'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'payment_method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'bank'])],
            'transaction_no' => ['nullable', 'string', 'max:255', Rule::unique('donations')->where('payment_method', $request->input('payment_method'))],
            'visibility' => ['required', Rule::in(['public', 'anonymous', 'members'])],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'payment_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $proofPath = $request->file('payment_proof')?->store('donation-proofs', 'local');
        try {
            $donation = DB::transaction(function () use ($request, $project, $data, $proofPath): Donation {
                $project = CharityProject::whereKey($project->id)->lockForUpdate()->firstOrFail();
                abort_unless($project->project_status === 'running' && $project->visibility === 'public', 409, 'This project is not accepting public donations.');
                $donation = Donation::create([
                    ...collect($data)->except('payment_proof')->all(),
                    'project_id' => $project->id,
                    'donor_member_id' => $request->user('sanctum')?->member?->id,
                    'payment_proof' => $proofPath,
                    'donation_date' => now(), 'status' => 'pending',
                    'created_by' => $request->user('sanctum')?->id,
                ]);
                RecordActivity::add($request, 'donations', 'submitted', null, ['donation_id' => $donation->id, 'project_id' => $project->id]);

                return $donation;
            });
        } catch (\Throwable $error) {
            if ($proofPath) {
                Storage::disk('local')->delete($proofPath);
            }
            throw $error;
        }

        return response()->json(['id' => $donation->id, 'status' => 'pending', 'message' => 'Donation submitted for verification.'], 201);
    }

    public function verify(Request $request, Donation $donation, VerifyDonationAction $action): JsonResponse
    {
        return response()->json($action->execute($request, $donation));
    }

    public function reject(Request $request, Donation $donation): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $donation = DB::transaction(function () use ($request, $donation, $data): Donation {
            $donation = Donation::whereKey($donation->id)->lockForUpdate()->firstOrFail();
            abort_unless($donation->status === 'pending', 409);
            $donation->update(['status' => 'rejected', 'rejection_reason' => $data['reason'], 'verified_by' => $request->user()->id]);
            RecordActivity::add($request, 'donations', 'rejected', null, ['donation_id' => $donation->id, 'reason' => $data['reason']]);

            return $donation;
        });

        return response()->json($donation);
    }

    public function proof(Request $request, Donation $donation): StreamedResponse
    {
        $this->authorizeView($request, $donation);
        abort_unless($donation->payment_proof && Storage::disk('local')->exists($donation->payment_proof), 404);

        return Storage::disk('local')->download($donation->payment_proof);
    }

    private function authorizeView(Request $request, Donation $donation): void
    {
        abort_unless($request->user()->can('manage-donations') || ($donation->donor_member_id !== null && $request->user()->member?->id === $donation->donor_member_id), 403);
    }
}
