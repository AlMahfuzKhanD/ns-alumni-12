<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Notice extends Model
{
    use SoftDeletes;

    protected $fillable = ['notice_type', 'title', 'slug', 'short_description', 'description', 'featured_image', 'published_at', 'expires_at', 'visibility', 'status', 'created_by', 'details', 'is_urgent'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'expires_at' => 'datetime', 'details' => 'array', 'is_urgent' => 'boolean'];
    }

    public function isLive(): bool
    {
        return $this->status === 'published' && $this->published_at && $this->published_at->lte(now()) && (! $this->expires_at || $this->expires_at->gt(now()));
    }
}
