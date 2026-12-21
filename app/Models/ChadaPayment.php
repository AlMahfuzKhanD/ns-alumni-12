<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChadaPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['monthly_chada_id', 'member_id', 'payment_method', 'transaction_no', 'amount', 'payment_date', 'payment_screenshot', 'collected_by', 'remarks'];

    protected $appends = ['receipt_no'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'payment_date' => 'datetime'];
    }

    public function chada(): BelongsTo
    {
        return $this->belongsTo(MonthlyChada::class, 'monthly_chada_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function getReceiptNoAttribute(): string
    {
        return 'NS12-CHADA-'.$this->payment_date->year.'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
