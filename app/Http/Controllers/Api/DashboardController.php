<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ChadaPayment;
use App\Models\CharityProject;
use App\Models\Donation;
use App\Models\FinancialTransaction;
use App\Models\HelpRequest;
use App\Models\Member;
use App\Models\MonthlyChada;
use App\Support\LedgerMath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function publicOverview(): JsonResponse
    {
        return response()->json([
            'active_members' => Member::where('membership_status', 'active')->count(),
            'verified_donations' => CharityProject::where('visibility', 'public')->sum('collected_amount'),
            'running_projects' => CharityProject::where('visibility', 'public')->where('project_status', 'running')->count(),
            'completed_projects' => CharityProject::where('visibility', 'public')->where('project_status', 'completed')->count(),
        ]);
    }

    public function admin(): JsonResponse
    {
        $month = now();

        return response()->json([
            'active_members' => Member::where('membership_status', 'active')->count(),
            'pending_members' => Member::where('membership_status', 'pending')->count(),
            'running_projects' => CharityProject::where('project_status', 'running')->count(),
            'pending_help_requests' => HelpRequest::where('approval_status', 'pending')->count(),
            'month_chada_paid' => MonthlyChada::where('year', $month->year)->where('month', $month->month)->sum('paid_amount'),
            'campaigns' => CharityProject::where('project_status', 'running')->withCount('verifiedDonations')->orderByDesc('id')->limit(5)
                ->get(['id', 'project_code', 'title', 'slug', 'collected_amount', 'target_amount']),
            'activities' => ActivityLog::with('user:id,name')->orderByDesc('id')->limit(8)->get(['id', 'user_id', 'module', 'action', 'created_at']),
            'cash_flow' => $this->cashFlow(),
        ]);
    }

    public function treasurer(): JsonResponse
    {
        $signed = LedgerMath::SIGNED_AMOUNT;
        $balance = LedgerMath::posted()->selectRaw("COALESCE(SUM({$signed}), 0) as balance")->value('balance');
        $byMethod = LedgerMath::posted()->selectRaw("payment_method, COALESCE(SUM({$signed}), 0) as balance")
            ->groupBy('payment_method')->pluck('balance', 'payment_method');

        return response()->json([
            'balance' => $balance,
            'by_method' => $byMethod,
            'outstanding_chada' => MonthlyChada::where('payment_status', '!=', 'cancelled')->sum('due_amount'),
            'members_with_dues' => MonthlyChada::where('due_amount', '>', 0)->distinct('member_id')->count('member_id'),
            'recent_transactions' => FinancialTransaction::where('status', 'posted')->orderByDesc('id')->limit(10)
                ->get(['id', 'transaction_type', 'direction', 'amount', 'description', 'payment_method', 'transaction_date']),
        ]);
    }

    public function member(Request $request): JsonResponse
    {
        $member = $request->user()->member;
        abort_unless($member && $member->membership_status === 'active', 403);
        $dues = MonthlyChada::where('member_id', $member->id)->orderByDesc('year')->orderByDesc('month')->get();
        $payments = ChadaPayment::where('member_id', $member->id)->with('chada:id,year,month')->orderByDesc('id')->limit(20)->get(['id', 'monthly_chada_id', 'member_id', 'amount', 'payment_date', 'payment_method', 'transaction_no']);
        $donations = Donation::where('donor_member_id', $member->id)->with('project:id,title,slug')->orderByDesc('id')->limit(20)->get(['id', 'project_id', 'amount', 'donation_date', 'status']);
        $donationLedgerIds = FinancialTransaction::where('reference_type', 'donation')->where('member_id', $member->id)->pluck('id');
        $donationTotal = LedgerMath::posted()->where(fn ($query) => $query->whereIn('financial_transactions.id', $donationLedgerIds)
            ->orWhere(fn ($query) => $query->where('reference_type', 'financial_transaction')->whereIn('reference_id', $donationLedgerIds)))
            ->selectRaw('COALESCE(SUM('.LedgerMath::SIGNED_AMOUNT.'), 0) as total')->value('total');

        return response()->json([
            'member' => $member->only(['id', 'full_name', 'member_code', 'batch_year', 'profession', 'blood_group', 'profile_image']),
            'due_total' => $dues->sum('due_amount'),
            'paid_total' => $dues->sum('paid_amount'),
            'verified_donation_total' => $donationTotal,
            'dues' => $dues->where('due_amount', '>', 0)->values(),
            'payments' => $payments,
            'donations' => $donations,
            'spotlight' => CharityProject::where('visibility', 'public')->where('project_status', 'running')->orderByDesc('id')->first(['id', 'project_code', 'title', 'slug', 'collected_amount', 'target_amount']),
        ]);
    }

    private function cashFlow(): array
    {
        $signed = LedgerMath::SIGNED_AMOUNT;
        $rows = LedgerMath::posted()->whereDate('transaction_date', '>=', now()->startOfMonth()->subMonths(5)->toDateString())
            ->selectRaw("SUBSTR(transaction_date, 1, 7) as month, COALESCE(SUM(CASE WHEN {$signed} > 0 THEN {$signed} ELSE 0 END), 0) as income, COALESCE(SUM(CASE WHEN {$signed} < 0 THEN -({$signed}) ELSE 0 END), 0) as expense")
            ->groupByRaw('SUBSTR(transaction_date, 1, 7)')->get()->keyBy('month');
        $result = [];
        for ($i = 5; $i >= 0; $i--) {
            $key = now()->startOfMonth()->subMonths($i)->format('Y-m');
            $result[] = ['name' => $key, 'income' => (float) ($rows[$key]->income ?? 0), 'expense' => (float) ($rows[$key]->expense ?? 0)];
        }

        return $result;
    }
}
