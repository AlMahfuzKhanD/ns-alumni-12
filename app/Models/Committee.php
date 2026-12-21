<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Committee extends Model
{
    protected $fillable = ['committee_name', 'committee_type', 'start_date', 'end_date', 'status', 'description'];

    protected function casts(): array
    {
        return ['status' => 'boolean', 'start_date' => 'date', 'end_date' => 'date'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CommitteeMember::class)->orderBy('serial');
    }
}
