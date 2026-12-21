<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Http\Request;

class RecordActivity
{
    public static function add(Request $request, string $module, string $action, ?array $old = null, ?array $new = null): void
    {
        ActivityLog::create([
            'user_id' => $request->user()?->id,
            'module' => $module,
            'action' => $action,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
