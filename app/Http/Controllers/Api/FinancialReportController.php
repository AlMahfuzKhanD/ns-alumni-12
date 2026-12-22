<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\LedgerMath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReportController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $query = $this->filtered($request);
        $signed = LedgerMath::SIGNED_AMOUNT;
        $totals = (clone $query)->selectRaw("COUNT(*) as transaction_count,
            COALESCE(SUM(CASE WHEN transaction_type = 'income' THEN amount ELSE 0 END), 0) as income,
            COALESCE(SUM(CASE WHEN transaction_type = 'expense' THEN amount ELSE 0 END), 0) as expense,
            COALESCE(SUM(CASE WHEN transaction_type IN ('adjustment','refund') THEN {$signed} ELSE 0 END), 0) as corrections,
            COALESCE(SUM({$signed}), 0) as balance")->first();

        $byCategory = (clone $query)->join('account_categories as categories', 'categories.id', '=', 'financial_transactions.category_id')
            ->selectRaw("categories.id, categories.category_name, categories.category_type, COUNT(*) as transaction_count, COALESCE(SUM({$signed}), 0) as net")
            ->groupBy('categories.id', 'categories.category_name', 'categories.category_type')->orderBy('categories.category_name')->get();
        $byProject = (clone $query)->whereNotNull('financial_transactions.project_id')
            ->leftJoin('charity_projects as projects', 'projects.id', '=', 'financial_transactions.project_id')
            ->selectRaw("financial_transactions.project_id, projects.title, COALESCE(SUM(CASE WHEN {$signed} > 0 THEN {$signed} ELSE 0 END), 0) as credits, COALESCE(SUM(CASE WHEN {$signed} < 0 THEN -({$signed}) ELSE 0 END), 0) as debits, COALESCE(SUM({$signed}), 0) as balance")
            ->groupBy('financial_transactions.project_id', 'projects.title')->orderBy('projects.title')->get();
        $byMonth = (clone $query)->selectRaw("SUBSTR(transaction_date, 1, 7) as month, COALESCE(SUM(CASE WHEN {$signed} > 0 THEN {$signed} ELSE 0 END), 0) as credits, COALESCE(SUM(CASE WHEN {$signed} < 0 THEN -({$signed}) ELSE 0 END), 0) as debits, COALESCE(SUM({$signed}), 0) as balance")
            ->groupByRaw('SUBSTR(transaction_date, 1, 7)')->orderBy('month')->get();
        $byMethod = (clone $query)->selectRaw("payment_method, COALESCE(SUM({$signed}), 0) as balance")
            ->groupBy('payment_method')->orderBy('payment_method')->get();
        $byMember = (clone $query)->whereNotNull('financial_transactions.member_id')
            ->join('members', 'members.id', '=', 'financial_transactions.member_id')
            ->selectRaw("members.id, members.member_code, members.full_name, COALESCE(SUM({$signed}), 0) as balance")
            ->groupBy('members.id', 'members.member_code', 'members.full_name')->orderBy('members.full_name')->get();

        return response()->json(compact('totals', 'byCategory', 'byProject', 'byMonth', 'byMethod', 'byMember'));
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)
            ->leftJoin('account_categories as categories', 'categories.id', '=', 'financial_transactions.category_id')
            ->select('financial_transactions.*', 'categories.category_name as export_category')
            ->orderBy('financial_transactions.transaction_date')->orderBy('financial_transactions.id');

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['ID', 'Date', 'Type', 'Status', 'Direction', 'Category', 'Project ID', 'Member ID', 'Amount', 'Payment Method', 'Reference Type', 'Reference ID', 'Description']);
            foreach ($query->cursor() as $entry) {
                $cells = [$entry->id, $entry->transaction_date->toDateTimeString(), $entry->transaction_type,
                    $entry->status, $entry->direction, $entry->export_category,
                    $entry->project_id, $entry->member_id, $entry->amount, $entry->payment_method,
                    $entry->reference_type, $entry->reference_id, $entry->description];
                fputcsv($output, array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+\-@]/u', $value) ? "'".$value : $value, $cells));
            }
            fclose($output);
        }, 'ns12-financial-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request): Builder
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'category_id' => ['nullable', 'integer', 'exists:account_categories,id'],
            'project_id' => ['nullable', 'integer', 'exists:charity_projects,id'],
            'payment_method' => ['nullable', Rule::in(['cash', 'bkash', 'nagad', 'bank'])],
        ]);

        return LedgerMath::posted()
            ->when($filters['from'] ?? null, fn ($query, $value) => $query->whereDate('transaction_date', '>=', $value))
            ->when($filters['to'] ?? null, fn ($query, $value) => $query->whereDate('transaction_date', '<=', $value))
            ->when($filters['category_id'] ?? null, fn ($query, $value) => $query->where('category_id', $value))
            ->when($filters['project_id'] ?? null, fn ($query, $value) => $query->where('project_id', $value))
            ->when($filters['payment_method'] ?? null, fn ($query, $value) => $query->where('payment_method', $value));
    }
}
