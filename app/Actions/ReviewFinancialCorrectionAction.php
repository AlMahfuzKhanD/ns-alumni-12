<?php

namespace App\Actions;

use App\Models\ChadaPayment;
use App\Models\CharityProject;
use App\Models\FinancialTransaction;
use App\Models\MonthlyChada;
use App\Support\RecordActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewFinancialCorrectionAction
{
    public function execute(Request $request, FinancialTransaction $correction, string $decision): FinancialTransaction
    {
        return DB::transaction(function () use ($request, $correction, $decision): FinancialTransaction {
            $correction = FinancialTransaction::whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if ($correction->status !== 'pending' || ! in_array($correction->transaction_type, ['adjustment', 'refund'], true)) {
                throw ValidationException::withMessages(['transaction' => 'Only pending corrections can be reviewed.']);
            }
            $original = FinancialTransaction::whereKey($correction->reference_id)->lockForUpdate()->firstOrFail();
            if ($correction->reference_type !== 'financial_transaction' || $original->status !== 'posted') {
                throw ValidationException::withMessages(['transaction' => 'Original transaction is unavailable.']);
            }

            if ($decision === 'approve') {
                $this->syncSourceSummaries($original, $correction);
            }
            $correction->update([
                'status' => $decision === 'approve' ? 'posted' : 'rejected',
                'approved_by' => $request->user()->id, 'approved_at' => now(),
            ]);
            RecordActivity::add($request, 'accounting', 'correction_'.$decision, ['status' => 'pending'], [
                'transaction_id' => $correction->id, 'original_id' => $original->id,
                'status' => $correction->status, 'amount' => $correction->amount,
            ]);

            return $correction->fresh();
        });
    }

    private function syncSourceSummaries(FinancialTransaction $original, FinancialTransaction $correction): void
    {
        $amount = $correction->amount;
        if ($original->project_id) {
            $project = CharityProject::withTrashed()->whereKey($original->project_id)->lockForUpdate()->firstOrFail();
            $field = $original->transaction_type === 'income' ? 'collected_amount' : 'expense_amount';
            if ((float) $project->{$field} < (float) $amount) {
                throw ValidationException::withMessages(['amount' => 'Correction exceeds the current project summary.']);
            }
            if ($field === 'collected_amount' && (float) $project->collected_amount - (float) $amount < (float) $project->expense_amount) {
                throw ValidationException::withMessages(['amount' => 'Project funds already spent cannot be refunded.']);
            }
            $project->decrement($field, $amount);
        }

        if ($original->reference_type === 'chada_payment') {
            $payment = ChadaPayment::findOrFail($original->reference_id);
            $due = MonthlyChada::whereKey($payment->monthly_chada_id)->lockForUpdate()->firstOrFail();
            $paid = (int) round((float) $due->paid_amount * 100) - (int) round((float) $amount * 100);
            $remaining = (int) round((float) $due->due_amount * 100) + (int) round((float) $amount * 100);
            if ($paid < 0) {
                throw ValidationException::withMessages(['amount' => 'Correction exceeds the paid chada total.']);
            }
            $due->update([
                'paid_amount' => number_format($paid / 100, 2, '.', ''),
                'due_amount' => number_format($remaining / 100, 2, '.', ''),
                'payment_status' => $paid === 0 ? 'pending' : 'partial',
            ]);
        }
    }
}
