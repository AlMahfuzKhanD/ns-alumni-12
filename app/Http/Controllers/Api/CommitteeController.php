<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Support\RecordActivity;
use App\Support\SyncCommitteeRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommitteeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(['executive', 'advisor', 'special'])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        return response()->json(Committee::query()
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('committee_type', $type))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status === 'active'))
            ->with(['assignments.member' => fn ($query) => $query->select('id', 'member_code', 'full_name', 'profession', 'organization', 'profile_image')])
            ->orderByDesc('start_date')->get());
    }

    public function publicIndex(): JsonResponse
    {
        return response()->json(Committee::query()->where('status', true)
            ->whereDate('start_date', '<=', today())
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->with(['assignments' => fn ($query) => $query->where('is_active', true)
                ->with(['member' => fn ($query) => $query->select('id', 'member_code', 'full_name', 'profession', 'organization', 'profile_image')])])
            ->orderByDesc('start_date')->get());
    }

    public function show(Committee $committee): JsonResponse
    {
        return response()->json($committee->load('assignments.member'));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateCommittee($request);
        $committee = DB::transaction(function () use ($request, $data): Committee {
            $committee = Committee::create($data);
            RecordActivity::add($request, 'committees', 'created', null, ['committee_id' => $committee->id, ...$data]);

            return $committee;
        });

        return response()->json($committee, 201);
    }

    public function update(Request $request, Committee $committee): JsonResponse
    {
        $data = $this->validateCommittee($request, $committee);
        DB::transaction(function () use ($request, $committee, $data): void {
            $old = $committee->only(array_keys($data));
            $committee->update($data);
            RecordActivity::add($request, 'committees', 'updated', $old, ['committee_id' => $committee->id, ...$data]);
            $this->syncAssignedUsers($committee);
        });

        return response()->json($committee->fresh()->load('assignments.member'));
    }

    public function archive(Request $request, Committee $committee): JsonResponse
    {
        DB::transaction(function () use ($request, $committee): void {
            $committee->update(['status' => false]);
            RecordActivity::add($request, 'committees', 'archived', ['status' => true], ['committee_id' => $committee->id, 'status' => false]);
            $this->syncAssignedUsers($committee);
        });

        return response()->json(['message' => 'Committee archived.']);
    }

    public function assign(Request $request, Committee $committee): JsonResponse
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'designation' => ['required', 'string', 'max:100'],
            'serial' => ['nullable', 'integer', 'min:1'],
        ]);
        $member = Member::findOrFail($data['member_id']);
        $this->authorizeTreasurerDesignation($request, $data['designation']);
        abort_unless($member->membership_status === 'active' && $member->user, 422, 'Only active members with accounts can be assigned.');
        abort_unless($committee->status && (! $committee->end_date || $committee->end_date->greaterThanOrEqualTo(today())), 409, 'This committee term cannot receive assignments.');

        $assignment = DB::transaction(function () use ($request, $committee, $member, $data): CommitteeMember {
            $assignment = CommitteeMember::updateOrCreate(
                ['committee_id' => $committee->id, 'member_id' => $member->id],
                ['designation' => $data['designation'], 'serial' => $data['serial'] ?? null, 'is_active' => true]
            );
            RecordActivity::add($request, 'committees', 'member_assigned', null, ['committee_id' => $committee->id, 'member_id' => $member->id, 'designation' => $data['designation']]);
            SyncCommitteeRoles::forUser($member->user);

            return $assignment;
        });

        return response()->json($assignment->load('member'), 201);
    }

    public function updateAssignment(Request $request, CommitteeMember $assignment): JsonResponse
    {
        $data = $request->validate([
            'designation' => ['sometimes', 'required', 'string', 'max:100'],
            'serial' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['designation'])) {
            $this->authorizeTreasurerDesignation($request, $data['designation']);
        }
        DB::transaction(function () use ($request, $assignment, $data): void {
            $old = $assignment->only(array_keys($data));
            $assignment->update($data);
            RecordActivity::add($request, 'committees', 'assignment_updated', $old, ['assignment_id' => $assignment->id, ...$data]);
            if ($assignment->member->user) {
                SyncCommitteeRoles::forUser($assignment->member->user);
            }
        });

        return response()->json($assignment->fresh()->load('member'));
    }

    public function removeAssignment(Request $request, CommitteeMember $assignment): JsonResponse
    {
        DB::transaction(function () use ($request, $assignment): void {
            $assignment->update(['is_active' => false]);
            RecordActivity::add($request, 'committees', 'member_removed', ['assignment_id' => $assignment->id, 'is_active' => true], ['is_active' => false]);
            if ($assignment->member->user) {
                SyncCommitteeRoles::forUser($assignment->member->user);
            }
        });

        return response()->json(['message' => 'Assignment ended.']);
    }

    private function validateCommittee(Request $request, ?Committee $committee = null): array
    {
        $required = $committee ? 'sometimes' : 'required';

        $data = $request->validate([
            'committee_name' => [$required, 'string', 'max:255'],
            'committee_type' => [$required, Rule::in(['executive', 'advisor', 'special'])],
            'start_date' => [$required, 'date'],
            'end_date' => ['nullable', 'date'],
            'status' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $start = $data['start_date'] ?? $committee?->start_date?->toDateString();
        $end = array_key_exists('end_date', $data) ? $data['end_date'] : $committee?->end_date?->toDateString();
        if ($end && $start && $end < $start) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
        }

        return $data;
    }

    private function syncAssignedUsers(Committee $committee): void
    {
        $committee->load('assignments.member.user');
        foreach ($committee->assignments as $assignment) {
            if ($assignment->member?->user) {
                SyncCommitteeRoles::forUser($assignment->member->user);
            }
        }
    }

    private function authorizeTreasurerDesignation(Request $request, string $designation): void
    {
        abort_if(
            strcasecmp($designation, 'Treasurer') === 0 && ! $request->user()->hasRole('Super Admin'),
            403,
            'Only a Super Admin can assign the Treasurer designation.'
        );
    }
}
