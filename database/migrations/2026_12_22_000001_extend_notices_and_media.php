<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->json('details')->nullable();
            $table->boolean('is_urgent')->default(false);
        });
        Schema::table('media_files', function (Blueprint $table) {
            $table->string('original_name')->nullable();
            $table->string('collection')->nullable()->index();
            $table->unsignedBigInteger('related_id')->nullable()->index();
            $table->timestamp('deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_files', fn (Blueprint $table) => $table->dropColumn(['original_name', 'collection', 'related_id', 'deleted_at']));
        Schema::table('notices', fn (Blueprint $table) => $table->dropColumn(['details', 'is_urgent']));
    }
};
