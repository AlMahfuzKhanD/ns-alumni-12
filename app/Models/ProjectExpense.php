<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectExpense extends Model
{
    protected $fillable = ['project_id', 'category_id', 'amount', 'expense_date', 'description', 'proof_path', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'expense_date' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CharityProject::class, 'project_id');
    }
}
