<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A zone's saved changes. */
    public function up(): void
    {
        Schema::create('zone_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('ops')->comment('the applied ops, as the sheet library writes them (each names its sheet)');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['zone_id', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_changes');
    }
};
