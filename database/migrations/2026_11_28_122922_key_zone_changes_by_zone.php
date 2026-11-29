<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Saved changes keyed by zone. */
    public function up(): void
    {
        Schema::dropIfExists('zone_changes');
        Schema::create('zone_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('ops')->comment('the applied ops, as the sheet library writes them (each names its sheet)');
            $table->timestamp('created_at')->nullable();
            $table->unique(['zone_id', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_changes');
        Schema::create('zone_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sheet_id')->constrained('zone_sheets')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('ops');
            $table->timestamp('created_at')->nullable();
            $table->unique(['sheet_id', 'version']);
        });
    }
};
