<?php

namespace App\Actions;

use App\Models\AccountCategory;
use App\Models\CharityProject;
use App\Models\FinancialTransaction;
use App\Models\ProjectExpense;
use App\Support\RecordActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordProjectExpenseAction
{
    public function execute(Request $request, CharityProject $project, array $data, ?string $proofPath): ProjectExpense
    {
        return DB::transaction(function () use ($request, $project, $data, $proofPath): ProjectExpense {
            $project = CharityProject::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($project->project_status !== 'running') {
                throw ValidationException::withMessages(['project' => 'Only running projects can record expenses.']);
            }
            $amountCents = (int) round((float) $data['amount'] * 100);
            $availableCents = (int) round(((float) $project->collected_amount - (float) $project->expense_amount) * 100);
            if ($amountCents < 1 || $amountCents > $availableCents) {
                throw ValidationException::withMessages(['amount' => 'Expense exceeds verified funds available for this project.']);
            }
            $category = AccountCategory::firstOrCreate(['category_name' => $data['category'], 'category_type' => 'expense'], ['status' => true]);
            $expense = ProjectExpense::create([
                'project_id' => $project->id, 'category_id' => $category->id,
                'amount' => $data['amount'], 'expense_date' => $data['expense_date'] ?? now(),
                'description' => $data['description'], 'proof_path' => $proofPath,
                'created_by' => $request->user()->id,
            ]);
            FinancialTransaction::create([
                'transaction_type' => 'expense', 'category_id' => $category->id,
                'project_id' => $project->id, 'reference_type' => 'project_expense',
                'reference_id' => $expense->id, 'amount' => $expense->amount,
                'transaction_date' => $expense->expense_date,
                'payment_method' => $data['payment_method'],
                'description' => $expense->description, 'created_by' => $request->user()->id,
            ]);
            $project->increment('expense_amount', $expense->amount);
            RecordActivity::add($request, 'projects', 'expense_recorded', null, [
                'project_id' => $project->id, 'expense_id' => $expense->id, 'amount' => $expense->amount,
            ]);

            return $expense;
        });
    }
}
