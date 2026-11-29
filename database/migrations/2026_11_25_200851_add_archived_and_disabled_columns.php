<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Disabled users and archived forms. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable()->after('locale');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('closes_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('disabled_at');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
