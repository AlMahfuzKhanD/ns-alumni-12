<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charity_projects', function (Blueprint $table) {
            $table->id();
            $table->string('project_code')->unique();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('project_type');
            $table->string('beneficiary_name');
            $table->enum('beneficiary_type', ['teacher', 'member', 'non_member', 'institution']);
            $table->string('beneficiary_image')->nullable();
            $table->decimal('target_amount', 14, 2);
            $table->decimal('collected_amount', 14, 2)->default(0);
            $table->decimal('expense_amount', 14, 2)->default(0);
            $table->text('short_description');
            $table->longText('full_description');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->enum('visibility', ['public', 'members', 'committee'])->default('public');
            $table->enum('project_status', ['draft', 'running', 'completed', 'cancelled'])->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charity_projects');
    }
};
