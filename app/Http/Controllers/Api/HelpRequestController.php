<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HelpRequest;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HelpRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'requester_name' => ['required', 'string', 'max:255'],
            'requester_phone' => ['required', 'regex:/^01[0-9]{9}$/'],
            'help_type' => ['required', 'string', 'max:100'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:20000'],
            'requested_amount' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
        ]);
        $help = DB::transaction(function () use ($request, $data): HelpRequest {
            $help = HelpRequest::create([...$data, 'requester_member_id' => $request->user('sanctum')?->member?->id, 'approval_status' => 'pending']);
            RecordActivity::add($request, 'help_requests', 'submitted', null, ['help_request_id' => $help->id]);

            return $help;
        });

        return response()->json(['id' => $help->id, 'approval_status' => $help->approval_status, 'message' => 'Help request submitted for review.'], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(HelpRequest::where('requester_member_id', $request->user()->member?->id ?? 0)->orderByDesc('id')->paginate(20));
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(['pending', 'reviewing', 'approved', 'rejected', 'completed'])]]);

        return response()->json(HelpRequest::query()
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('approval_status', $value))
            ->orderByDesc('id')->paginate(20));
    }

    public function review(Request $request, HelpRequest $help): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['reviewing', 'approved', 'rejected', 'completed'])],
            'approved_amount' => ['required_if:status,approved', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'review_notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $allowed = [
            'pending' => ['reviewing', 'approved', 'rejected'],
            'reviewing' => ['approved', 'rejected'],
            'approved' => ['completed'],
            'rejected' => [], 'completed' => [],
        ];
        $help = DB::transaction(function () use ($request, $help, $data, $allowed): HelpRequest {
            $help = HelpRequest::whereKey($help->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($data['status'], $allowed[$help->approval_status], true), 409, 'Invalid help request transition.');
            if ($data['status'] === 'approved' && $help->requested_amount !== null && (float) $data['approved_amount'] > (float) $help->requested_amount) {
                throw ValidationException::withMessages(['approved_amount' => 'Approved amount cannot exceed the requested amount.']);
            }
            $old = $help->approval_status;
            $help->update([
                'approval_status' => $data['status'],
                'approved_amount' => $data['status'] === 'approved' ? $data['approved_amount'] : $help->approved_amount,
                'review_notes' => $data['review_notes'] ?? $help->review_notes,
                'reviewed_by' => $request->user()->id,
            ]);
            RecordActivity::add($request, 'help_requests', 'reviewed', ['status' => $old], ['help_request_id' => $help->id, 'status' => $data['status']]);

            return $help;
        });

        return response()->json($help->fresh());
    }
}
