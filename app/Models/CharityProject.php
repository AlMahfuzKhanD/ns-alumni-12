<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CharityProject extends Model
{
    use SoftDeletes;

    protected $fillable = ['project_code', 'title', 'slug', 'project_type', 'beneficiary_name', 'beneficiary_type', 'beneficiary_image', 'target_amount', 'collected_amount', 'expense_amount', 'short_description', 'full_description', 'start_date', 'end_date', 'visibility', 'project_status', 'created_by', 'approved_by', 'submitted_at', 'approved_at', 'review_reason', 'completion_report'];

    protected function casts(): array
    {
        return ['target_amount' => 'decimal:2', 'collected_amount' => 'decimal:2', 'expense_amount' => 'decimal:2', 'start_date' => 'date', 'end_date' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class, 'project_id');
    }

    public function verifiedDonations(): HasMany
    {
        return $this->donations()->where('status', 'verified');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class, 'project_id');
    }
}
