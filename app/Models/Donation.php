<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Donation extends Model
{
    public $timestamps = false;

    protected $fillable = ['project_id', 'donor_member_id', 'donor_name', 'donor_phone', 'payment_method', 'transaction_no', 'amount', 'donation_date', 'remarks', 'created_by', 'status', 'visibility', 'payment_proof', 'verified_by', 'verified_at', 'rejection_reason'];

    protected $appends = ['receipt_no'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'donation_date' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CharityProject::class, 'project_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'donor_member_id');
    }

    public function getReceiptNoAttribute(): ?string
    {
        return $this->status === 'verified' ? 'NS12-DON-'.$this->donation_date->year.'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT) : null;
    }
}
