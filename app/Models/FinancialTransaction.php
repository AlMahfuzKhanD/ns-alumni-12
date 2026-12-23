<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinancialTransaction extends Model
{
    use SoftDeletes;

    protected $fillable = ['transaction_type', 'category_id', 'member_id', 'project_id', 'reference_type', 'reference_id', 'amount', 'transaction_date', 'payment_method', 'description', 'created_by', 'status', 'direction', 'reason', 'proof_path', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'transaction_date' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AccountCategory::class, 'category_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CharityProject::class, 'project_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
