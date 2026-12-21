<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('requester_name');
            $table->string('requester_phone');
            $table->string('help_type');
            $table->string('subject');
            $table->longText('description');
            $table->decimal('requested_amount', 14, 2)->nullable();
            $table->enum('approval_status', ['pending', 'reviewing', 'approved', 'rejected', 'completed'])->default('pending')->index();
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_requests');
    }
};
