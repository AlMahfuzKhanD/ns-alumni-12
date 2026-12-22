<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MediaFile extends Model
{
    use SoftDeletes;

    public $timestamps = false;

    protected $fillable = ['file_name', 'file_path', 'file_type', 'file_size', 'disk', 'uploaded_by', 'original_name', 'collection', 'related_id'];

    protected $hidden = ['file_path', 'disk'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'deleted_at' => 'datetime'];
    }
}
