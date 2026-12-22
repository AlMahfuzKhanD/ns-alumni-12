<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charity_projects', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->longText('completion_report')->nullable();
        });
        Schema::table('donations', function (Blueprint $table) {
            $table->string('status')->default('pending')->index();
            $table->string('visibility')->default('public');
            $table->string('payment_proof')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unique(['payment_method', 'transaction_no']);
        });
        Schema::table('help_requests', function (Blueprint $table) {
            $table->text('review_notes')->nullable();
        });
        Schema::create('project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('charity_projects')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('account_categories')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->dateTime('expense_date');
            $table->text('description');
            $table->string('proof_path')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_expenses');
        Schema::table('help_requests', fn (Blueprint $table) => $table->dropColumn('review_notes'));
        Schema::table('donations', function (Blueprint $table) {
            $table->dropUnique(['payment_method', 'transaction_no']);
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['status', 'visibility', 'payment_proof', 'verified_at', 'rejection_reason']);
        });
        Schema::table('charity_projects', fn (Blueprint $table) => $table->dropColumn(['submitted_at', 'approved_at', 'review_reason', 'completion_report']));
    }
};
