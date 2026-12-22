<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Member extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'member_code', 'full_name', 'email', 'phone',
        'batch_year', 'address', 'blood_group', 'profession', 'organization',
        'bio', 'emergency_phone', 'profile_image', 'created_by',
        'membership_status',
        'reviewed_by', 'reviewed_at', 'rejection_reason', 'joined_at', 'updated_by',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CommitteeMember::class);
    }

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'joined_at' => 'date'];
    }
}
