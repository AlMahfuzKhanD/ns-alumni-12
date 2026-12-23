<?php

namespace App\Http\Controllers\Api;

use App\Actions\RequestFinancialCorrectionAction;
use App\Actions\ReviewFinancialCorrectionAction;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\ActivityLog;
use App\Models\FinancialTransaction;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['income', 'expense', 'adjustment', 'refund'])],
            'status' => ['nullable', Rule::in(['posted', 'pending', 'rejected'])],
            'category_id' => ['nullable', 'integer', 'exists:account_categories,id'],
            'project_id' => ['nullable', 'integer', 'exists:charity_projects,id'],
            'payment_method' => ['nullable', Rule::in(['cash', 'bkash', 'nagad', 'bank'])],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return response()->json(FinancialTransaction::query()
            ->with(['category:id,category_name,category_type', 'project:id,title,project_code', 'member:id,member_code,full_name', 'creator:id,name', 'approver:id,name'])
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where('description', 'like', "%{$value}%"))
            ->when($filters['type'] ?? null, fn ($query, $value) => $query->where('transaction_type', $value))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($filters['category_id'] ?? null, fn ($query, $value) => $query->where('category_id', $value))
            ->when($filters['project_id'] ?? null, fn ($query, $value) => $query->where('project_id', $value))
            ->when($filters['payment_method'] ?? null, fn ($query, $value) => $query->where('payment_method', $value))
            ->when($filters['from'] ?? null, fn ($query, $value) => $query->whereDate('transaction_date', '>=', $value))
            ->when($filters['to'] ?? null, fn ($query, $value) => $query->whereDate('transaction_date', '<=', $value))
            ->orderByDesc('transaction_date')->orderByDesc('id')->paginate($filters['per_page'] ?? 20));
    }

    public function show(FinancialTransaction $transaction): JsonResponse
    {
        return response()->json([
            'transaction' => $transaction->load(['category', 'project', 'member', 'creator:id,name', 'approver:id,name']),
            'corrections' => FinancialTransaction::where('reference_type', 'financial_transaction')
                ->where('reference_id', $transaction->id)->orderBy('id')->get(),
        ]);
    }

    public function storeIncome(Request $request): JsonResponse
    {
        return $this->storeEntry($request, 'income');
    }

    public function storeExpense(Request $request): JsonResponse
    {
        return $this->storeEntry($request, 'expense');
    }

    private function storeEntry(Request $request, string $type): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:account_categories,id'],
            'member_id' => ['nullable', 'integer', 'exists:members,id'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'transaction_date' => ['nullable', 'date', 'before_or_equal:now'],
            'payment_method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'bank'])],
            'description' => ['required', 'string', 'max:2000'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $category = AccountCategory::findOrFail($data['category_id']);
        if (! $category->status || $category->category_type !== $type) {
            throw ValidationException::withMessages(['category_id' => 'Choose an active category matching this transaction type.']);
        }
        $proofPath = $request->file('proof')?->store('accounting-proofs', 'local');
        try {
            $entry = DB::transaction(function () use ($request, $data, $type, $proofPath): FinancialTransaction {
                $entry = FinancialTransaction::create([
                    'transaction_type' => $type, 'category_id' => $data['category_id'],
                    'member_id' => $data['member_id'] ?? null,
                    'reference_type' => 'manual_'.$type,
                    'amount' => $data['amount'], 'transaction_date' => $data['transaction_date'] ?? now(),
                    'payment_method' => $data['payment_method'], 'description' => $data['description'],
                    'proof_path' => $proofPath, 'created_by' => $request->user()->id,
                    'status' => 'posted',
                ]);
                RecordActivity::add($request, 'accounting', $type.'_created', null, [
                    'transaction_id' => $entry->id, 'amount' => $entry->amount,
                ]);

                return $entry;
            });
        } catch (\Throwable $error) {
            if ($proofPath) {
                Storage::disk('local')->delete($proofPath);
            }
            throw $error;
        }

        return response()->json($entry->load('category'), 201);
    }

    public function requestCorrection(Request $request, FinancialTransaction $transaction, RequestFinancialCorrectionAction $action): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['adjustment', 'refund'])],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'reason' => ['required', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json($action->execute($request, $transaction, $data), 201);
    }

    public function reviewCorrection(Request $request, FinancialTransaction $transaction, ReviewFinancialCorrectionAction $action): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]]);

        return response()->json($action->execute($request, $transaction, $data['decision']));
    }

    public function proof(FinancialTransaction $transaction): StreamedResponse
    {
        abort_unless($transaction->proof_path && Storage::disk('local')->exists($transaction->proof_path), 404);

        return Storage::disk('local')->download($transaction->proof_path);
    }

    public function audit(Request $request): JsonResponse
    {
        return response()->json(ActivityLog::query()->whereIn('module', ['accounting', 'chada_payments', 'donations', 'projects'])
            ->with('user:id,name')->orderByDesc('id')->paginate(30));
    }
}
