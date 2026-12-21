<?php

namespace App\Actions;

use App\Models\Member;
use App\Models\MonthlyChada;
use App\Models\MonthlyChadaSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GenerateMonthlyChadaAction
{
    public function execute(int $year, int $month): int
    {
        if ($year < 1900 || $year > 9999 || $month < 1 || $month > 12) {
            throw ValidationException::withMessages(['month' => 'A valid year and month are required.']);
        }

        $setting = MonthlyChadaSetting::where('year', $year)->where('status', true)->first();
        if (! $setting) {
            throw ValidationException::withMessages(['year' => 'Configure an active monthly chada rate for this year first.']);
        }

        $monthEnd = CarbonImmutable::create($year, $month, 1)->endOfMonth();

        return DB::transaction(function () use ($year, $month, $monthEnd, $setting): int {
            $created = 0;
            Member::query()->where('membership_status', 'active')
                ->where(fn ($query) => $query->whereNull('joined_at')->orWhereDate('joined_at', '<=', $monthEnd))
                ->orderBy('id')->chunkById(200, function ($members) use ($year, $month, $setting, &$created): void {
                    $now = now();
                    $rows = $members->map(fn (Member $member) => [
                        'member_id' => $member->id, 'year' => $year, 'month' => $month,
                        'payable_amount' => $setting->monthly_amount, 'paid_amount' => 0,
                        'due_amount' => $setting->monthly_amount, 'payment_status' => 'pending',
                        'created_at' => $now, 'updated_at' => $now,
                    ])->all();
                    $created += MonthlyChada::insertOrIgnore($rows);
                });

            return $created;
        });
    }
}
