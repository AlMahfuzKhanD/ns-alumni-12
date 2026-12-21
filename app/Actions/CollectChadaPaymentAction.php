<?php

namespace App\Actions;

use App\Models\AccountCategory;
use App\Models\ChadaPayment;
use App\Models\FinancialTransaction;
use App\Models\MonthlyChada;
use App\Support\RecordActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollectChadaPaymentAction
{
    public function execute(Request $request, array $data, ?string $proofPath = null): ChadaPayment
    {
        return DB::transaction(function () use ($request, $data, $proofPath): ChadaPayment {
            $due = MonthlyChada::whereKey($data['monthly_chada_id'])->lockForUpdate()->firstOrFail();
            if ($due->payment_status === 'cancelled' || $due->payment_status === 'paid') {
                throw ValidationException::withMessages(['monthly_chada_id' => 'This due cannot receive another payment.']);
            }

            $amountCents = (int) round((float) $data['amount'] * 100);
            $dueCents = (int) round((float) $due->due_amount * 100);
            if ($amountCents < 1 || $amountCents > $dueCents) {
                throw ValidationException::withMessages(['amount' => 'Payment must be positive and cannot exceed the remaining due.']);
            }

            $payment = ChadaPayment::create([
                'monthly_chada_id' => $due->id, 'member_id' => $due->member_id,
                'payment_method' => $data['payment_method'],
                'transaction_no' => $data['transaction_no'] ?? null,
                'amount' => number_format($amountCents / 100, 2, '.', ''),
                'payment_date' => $data['payment_date'] ?? now(),
                'payment_screenshot' => $proofPath,
                'collected_by' => $request->user()->id,
                'remarks' => $data['remarks'] ?? null,
            ]);

            $paidCents = (int) round((float) $due->paid_amount * 100) + $amountCents;
            $remainingCents = $dueCents - $amountCents;
            $due->update([
                'paid_amount' => number_format($paidCents / 100, 2, '.', ''),
                'due_amount' => number_format($remainingCents / 100, 2, '.', ''),
                'payment_status' => $remainingCents === 0 ? 'paid' : 'partial',
            ]);

            $categoryId = AccountCategory::firstOrCreate([
                'category_name' => 'Monthly Chada', 'category_type' => 'income',
            ], ['status' => true])->id;

            FinancialTransaction::create([
                'transaction_type' => 'income', 'category_id' => $categoryId,
                'member_id' => $due->member_id, 'reference_type' => 'chada_payment',
                'reference_id' => $payment->id, 'amount' => $payment->amount,
                'transaction_date' => $payment->payment_date,
                'payment_method' => $payment->payment_method,
                'description' => "Monthly chada {$due->year}-".str_pad((string) $due->month, 2, '0', STR_PAD_LEFT),
                'created_by' => $request->user()->id,
            ]);
            RecordActivity::add($request, 'chada_payments', 'collected', null, [
                'payment_id' => $payment->id, 'due_id' => $due->id, 'amount' => $payment->amount,
            ]);

            return $payment->load(['member', 'chada', 'collector']);
        });
    }
}
