<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('email')->nullable()->change());
        Schema::table('members', fn (Blueprint $table) => $table->string('member_code')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('email')->nullable(false)->change());
        Schema::table('members', fn (Blueprint $table) => $table->string('member_code')->nullable(false)->change());
    }
};
