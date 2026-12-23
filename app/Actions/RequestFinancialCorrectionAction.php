<?php

namespace App\Actions;

use App\Models\FinancialTransaction;
use App\Support\RecordActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestFinancialCorrectionAction
{
    public function execute(Request $request, FinancialTransaction $original, array $data): FinancialTransaction
    {
        return DB::transaction(function () use ($request, $original, $data): FinancialTransaction {
            $original = FinancialTransaction::whereKey($original->id)->lockForUpdate()->firstOrFail();
            if ($original->status !== 'posted' || ! in_array($original->transaction_type, ['income', 'expense'], true)) {
                throw ValidationException::withMessages(['transaction' => 'Only posted income or expense entries can be corrected.']);
            }
            if ($data['kind'] === 'refund' && $original->transaction_type !== 'income') {
                throw ValidationException::withMessages(['kind' => 'Refunds must reference an income entry.']);
            }

            $reserved = FinancialTransaction::query()->where('reference_type', 'financial_transaction')
                ->where('reference_id', $original->id)->whereIn('status', ['pending', 'posted'])
                ->sum('amount');
            $remaining = (int) round(((float) $original->amount - (float) $reserved) * 100);
            $requested = (int) round((float) $data['amount'] * 100);
            if ($requested < 1 || $requested > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Correction exceeds the uncorrected amount.']);
            }

            $correction = FinancialTransaction::create([
                'transaction_type' => $data['kind'], 'category_id' => $original->category_id,
                'member_id' => $original->member_id, 'project_id' => $original->project_id,
                'reference_type' => 'financial_transaction', 'reference_id' => $original->id,
                'amount' => $data['amount'], 'transaction_date' => now(),
                'payment_method' => $original->payment_method,
                'description' => $data['description'] ?? 'Correction of transaction #'.$original->id,
                'created_by' => $request->user()->id, 'status' => 'pending',
                'direction' => $original->transaction_type === 'income' ? 'debit' : 'credit',
                'reason' => $data['reason'],
            ]);
            RecordActivity::add($request, 'accounting', 'correction_requested', null, [
                'transaction_id' => $correction->id, 'original_id' => $original->id,
                'kind' => $data['kind'], 'amount' => $correction->amount,
            ]);

            return $correction;
        });
    }
}
