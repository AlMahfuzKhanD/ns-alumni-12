<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('charity_projects')->restrictOnDelete();
            $table->foreignId('donor_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('donor_name')->nullable();
            $table->string('donor_phone')->nullable();
            $table->enum('payment_method', ['cash', 'bkash', 'nagad', 'bank']);
            $table->string('transaction_no')->nullable()->index();
            $table->decimal('amount', 14, 2);
            $table->dateTime('donation_date');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};
