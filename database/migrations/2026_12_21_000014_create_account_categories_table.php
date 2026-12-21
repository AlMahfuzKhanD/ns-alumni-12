<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_categories', function (Blueprint $table) {
            $table->id();
            $table->string('category_name');
            $table->enum('category_type', ['income', 'expense']);
            $table->boolean('status')->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['category_name', 'category_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_categories');
    }
};
