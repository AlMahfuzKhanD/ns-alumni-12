<?php

namespace App\Http\Controllers\Api;

use App\Actions\GenerateMonthlyChadaAction;
use App\Http\Controllers\Controller;
use App\Models\MonthlyChada;
use App\Models\MonthlyChadaSetting;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChadaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:1900,9999'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'status' => ['nullable', Rule::in(['pending', 'partial', 'paid', 'cancelled'])],
            'member_id' => ['nullable', 'integer', 'exists:members,id'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $canViewAll = $request->user()->can('collect-chada') || $request->user()->hasAnyRole(['Admin', 'Super Admin']);
        $query = MonthlyChada::query()->with(['member:id,member_code,full_name,batch_year']);
        if (! $canViewAll) {
            $query->where('member_id', $request->user()->member?->id ?? 0);
        }

        return response()->json($query
            ->when($filters['year'] ?? null, fn ($query, $value) => $query->where('year', $value))
            ->when($filters['month'] ?? null, fn ($query, $value) => $query->where('month', $value))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('payment_status', $value))
            ->when($canViewAll && ($filters['member_id'] ?? null), fn ($query) => $query->where('member_id', $filters['member_id']))
            ->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20));
    }

    public function settings(): JsonResponse
    {
        return response()->json(MonthlyChadaSetting::orderByDesc('year')->get());
    }

    public function saveSetting(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:1900,9999'],
            'monthly_amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'late_fee' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'status' => ['sometimes', 'boolean'],
        ]);

        $setting = DB::transaction(function () use ($request, $data): MonthlyChadaSetting {
            $setting = MonthlyChadaSetting::updateOrCreate(['year' => $data['year']], [
                'monthly_amount' => $data['monthly_amount'],
                'late_fee' => $data['late_fee'] ?? 0,
                'status' => $data['status'] ?? true,
            ]);
            RecordActivity::add($request, 'monthly_chada_settings', 'saved', null, ['year' => $setting->year, 'monthly_amount' => $setting->monthly_amount]);

            return $setting;
        });

        return response()->json($setting);
    }

    public function generate(Request $request, GenerateMonthlyChadaAction $action): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:1900,9999'],
            'month' => ['required', 'integer', 'between:1,12'],
        ]);
        $created = $action->execute($data['year'], $data['month']);
        RecordActivity::add($request, 'monthly_chadas', 'generated', null, [...$data, 'created' => $created]);

        return response()->json(['created' => $created, 'year' => $data['year'], 'month' => $data['month']]);
    }

    public function report(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:1900,9999'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ]);
        $query = MonthlyChada::query();
        if (! $request->user()->can('collect-chada') && ! $request->user()->hasAnyRole(['Admin', 'Super Admin'])) {
            $query->where('member_id', $request->user()->member?->id ?? 0);
        }
        $totals = $query->when($filters['year'] ?? null, fn ($query, $value) => $query->where('year', $value))
            ->when($filters['month'] ?? null, fn ($query, $value) => $query->where('month', $value))
            ->selectRaw('COUNT(*) as dues_count, COALESCE(SUM(payable_amount), 0) as payable, COALESCE(SUM(paid_amount), 0) as paid, COALESCE(SUM(due_amount), 0) as outstanding, COALESCE(SUM(CASE WHEN due_amount > 0 THEN 1 ELSE 0 END), 0) as members_with_dues')
            ->first();

        return response()->json($totals);
    }
}
