<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HelpRequest extends Model
{
    protected $fillable = ['requester_member_id', 'requester_name', 'requester_phone', 'help_type', 'subject', 'description', 'requested_amount', 'approval_status', 'approved_amount', 'reviewed_by', 'review_notes'];

    protected function casts(): array
    {
        return ['requested_amount' => 'decimal:2', 'approved_amount' => 'decimal:2'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'requester_member_id');
    }
}
