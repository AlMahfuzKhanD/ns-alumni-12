<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinancialTransaction extends Model
{
    use SoftDeletes;

    protected $fillable = ['transaction_type', 'category_id', 'member_id', 'project_id', 'reference_type', 'reference_id', 'amount', 'transaction_date', 'payment_method', 'description', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'transaction_date' => 'datetime'];
    }
}
