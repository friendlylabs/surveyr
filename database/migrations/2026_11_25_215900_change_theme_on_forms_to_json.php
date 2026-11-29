<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The form's theme choices as JSON. */
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->json('theme')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->string('theme', 50)->nullable()->change();
        });
    }
};
