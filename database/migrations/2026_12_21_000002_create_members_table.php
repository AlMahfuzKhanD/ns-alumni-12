<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('member_code')->nullable()->unique();
            $table->string('full_name');
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone')->unique();
            $table->string('emergency_phone')->nullable();
            $table->enum('gender', ['male', 'female', 'other'])->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('profession')->nullable();
            $table->string('organization')->nullable();
            $table->unsignedSmallInteger('batch_year');
            $table->date('date_of_birth')->nullable();
            $table->text('address')->nullable();
            $table->text('bio')->nullable();
            $table->enum('membership_status', ['pending', 'active', 'inactive', 'suspended'])->default('pending')->index();
            $table->string('profile_image')->nullable();
            $table->date('joined_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['batch_year', 'membership_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
