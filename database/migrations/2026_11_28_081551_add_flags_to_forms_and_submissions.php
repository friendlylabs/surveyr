<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The form's flag group and the response's flag. */
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->foreignId('flag_group_id')->nullable()->after('settings')->constrained()->nullOnDelete();
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->string('flag', 16)->nullable()->after('meta')->comment('the key of a flag in the form\'s group');
            $table->foreignId('flagged_by')->nullable()->after('flag')->constrained('users')->nullOnDelete();
            $table->timestamp('flagged_at')->nullable()->after('flagged_by');
            $table->index(['form_id', 'flag']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropIndex(['form_id', 'flag']);
            $table->dropConstrainedForeignId('flagged_by');
            $table->dropColumn(['flag', 'flagged_at']);
        });
        Schema::table('forms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('flag_group_id');
        });
    }
};
