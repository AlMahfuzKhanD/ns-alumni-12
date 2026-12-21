<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonthlyChada extends Model
{
    protected $fillable = ['member_id', 'year', 'month', 'payable_amount', 'paid_amount', 'due_amount', 'payment_status'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'month' => 'integer', 'payable_amount' => 'decimal:2', 'paid_amount' => 'decimal:2', 'due_amount' => 'decimal:2'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ChadaPayment::class);
    }
}
