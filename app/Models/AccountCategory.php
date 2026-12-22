<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountCategory extends Model
{
    public $timestamps = false;

    protected $fillable = ['category_name', 'category_type', 'status', 'description'];

    protected function casts(): array
    {
        return ['status' => 'boolean'];
    }
}
