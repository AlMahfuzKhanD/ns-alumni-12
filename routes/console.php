<?php

use App\Actions\GenerateMonthlyChadaAction;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('chada:generate {year?} {month?}', function (GenerateMonthlyChadaAction $action) {
    $year = (int) ($this->argument('year') ?? now()->year);
    $month = (int) ($this->argument('month') ?? now()->month);
    try {
        $created = $action->execute($year, $month);
    } catch (ValidationException $error) {
        $this->error(collect($error->errors())->flatten()->first());

        return 1;
    }
    $this->info("Created {$created} chada dues for {$year}-".str_pad((string) $month, 2, '0', STR_PAD_LEFT));

    return 0;
})->purpose('Generate monthly chada dues for active members');

Schedule::command('chada:generate')->monthlyOn(1, '00:05')->withoutOverlapping();
