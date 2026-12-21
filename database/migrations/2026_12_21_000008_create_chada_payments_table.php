<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chada_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_chada_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->enum('payment_method', ['cash', 'bkash', 'nagad', 'bank']);
            $table->string('transaction_no')->nullable()->index();
            $table->decimal('amount', 12, 2);
            $table->dateTime('payment_date');
            $table->string('payment_screenshot')->nullable();
            $table->foreignId('collected_by')->constrained('users')->restrictOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chada_payments');
    }
};
