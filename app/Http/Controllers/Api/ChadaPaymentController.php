<?php

namespace App\Http\Controllers\Api;

use App\Actions\CollectChadaPaymentAction;
use App\Http\Controllers\Controller;
use App\Models\ChadaPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChadaPaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'member_id' => ['nullable', 'integer', 'exists:members,id'],
            'year' => ['nullable', 'integer', 'between:1900,9999'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $canViewAll = $request->user()->can('collect-chada') || $request->user()->hasAnyRole(['Admin', 'Super Admin']);
        $query = ChadaPayment::query()->with(['member:id,member_code,full_name,batch_year', 'chada:id,year,month,payable_amount,paid_amount,due_amount,payment_status', 'collector:id,name']);
        if (! $canViewAll) {
            $query->where('member_id', $request->user()->member?->id ?? 0);
        }

        return response()->json($query
            ->when($canViewAll && ($filters['member_id'] ?? null), fn ($query) => $query->where('member_id', $filters['member_id']))
            ->when($filters['year'] ?? null, fn ($query, $value) => $query->whereHas('chada', fn ($subquery) => $subquery->where('year', $value)))
            ->when($filters['month'] ?? null, fn ($query, $value) => $query->whereHas('chada', fn ($subquery) => $subquery->where('month', $value)))
            ->orderByDesc('id')->paginate($filters['per_page'] ?? 20));
    }

    public function store(Request $request, CollectChadaPaymentAction $action): JsonResponse
    {
        $data = $request->validate([
            'monthly_chada_id' => ['required', 'integer', 'exists:monthly_chadas,id'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'payment_method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'bank'])],
            'transaction_no' => ['nullable', 'string', 'max:255'],
            'payment_date' => ['nullable', 'date', 'before_or_equal:now'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'payment_screenshot' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $proofPath = $request->file('payment_screenshot')?->store('chada-proofs', 'local');
        try {
            $payment = $action->execute($request, $data, $proofPath);
        } catch (\Throwable $error) {
            if ($proofPath) {
                Storage::disk('local')->delete($proofPath);
            }
            throw $error;
        }

        return response()->json($payment, 201);
    }

    public function show(Request $request, ChadaPayment $payment): JsonResponse
    {
        $this->authorizeView($request, $payment);

        return response()->json($payment->load(['member:id,member_code,full_name,batch_year', 'chada:id,year,month,payable_amount,paid_amount,due_amount,payment_status', 'collector:id,name']));
    }

    public function proof(Request $request, ChadaPayment $payment): StreamedResponse
    {
        $this->authorizeView($request, $payment);
        abort_unless($payment->payment_screenshot && Storage::disk('local')->exists($payment->payment_screenshot), 404);

        return Storage::disk('local')->download($payment->payment_screenshot);
    }

    private function authorizeView(Request $request, ChadaPayment $payment): void
    {
        abort_unless($request->user()->can('collect-chada') || $request->user()->hasAnyRole(['Admin', 'Super Admin']) || $request->user()->member?->id === $payment->member_id, 403);
    }
}
