<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A sheet's rows. */
    public function up(): void
    {
        Schema::create('zone_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sheet_id')->constrained('zone_sheets')->cascadeOnDelete();
            $table->char('hash', 20)->comment('the row\'s key, unique in its sheet; the editor may mint it for new rows');
            $table->double('position');
            $table->json('cells')->comment('{column key: value}, empty cells left out');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->unique(['sheet_id', 'hash']);
            $table->index(['sheet_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_rows');
    }
};
