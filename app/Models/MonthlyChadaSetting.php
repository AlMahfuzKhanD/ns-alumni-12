<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyChadaSetting extends Model
{
    public $timestamps = false;

    protected $fillable = ['year', 'monthly_amount', 'late_fee', 'status'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'monthly_amount' => 'decimal:2', 'late_fee' => 'decimal:2', 'status' => 'boolean'];
    }
}
