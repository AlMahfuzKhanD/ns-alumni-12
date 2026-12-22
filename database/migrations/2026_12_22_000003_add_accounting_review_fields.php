<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_categories', function (Blueprint $table) {
            $table->text('description')->nullable();
        });
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->string('status')->default('posted')->index();
            $table->string('direction')->nullable();
            $table->text('reason')->nullable();
            $table->string('proof_path')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['status', 'direction', 'reason', 'proof_path', 'approved_at']);
        });
        Schema::table('account_categories', fn (Blueprint $table) => $table->dropColumn('description'));
    }
};
