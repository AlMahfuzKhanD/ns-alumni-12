<?php

namespace App\Http\Controllers\Api;

use App\Actions\RecordProjectExpenseAction;
use App\Http\Controllers\Controller;
use App\Models\CharityProject;
use App\Models\ProjectExpense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectExpenseController extends Controller
{
    public function store(Request $request, CharityProject $project, RecordProjectExpenseAction $action): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'expense_date' => ['nullable', 'date', 'before_or_equal:now'],
            'description' => ['required', 'string', 'max:2000'],
            'payment_method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'bank'])],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $proofPath = $request->file('proof')?->store('project-expenses', 'local');
        try {
            $expense = $action->execute($request, $project, $data, $proofPath);
        } catch (\Throwable $error) {
            if ($proofPath) {
                Storage::disk('local')->delete($proofPath);
            }
            throw $error;
        }

        return response()->json($expense, 201);
    }

    public function proof(ProjectExpense $expense): StreamedResponse
    {
        abort_unless($expense->proof_path && Storage::disk('local')->exists($expense->proof_path), 404);

        return Storage::disk('local')->download($expense->proof_path);
    }
}
