<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The zone sheets and columns each form reads. */
    public function up(): void
    {
        Schema::create('form_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->string('sheet', 100)->nullable()->comment('the ?sheet= the form asks for; null for the whole zone');
            $table->json('columns')->comment('the column names the form reads: value, label, filter, sort and unique-value columns');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->unique(['form_id', 'zone_id', 'sheet']);
            $table->index('zone_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('form_zones');
    }
};
