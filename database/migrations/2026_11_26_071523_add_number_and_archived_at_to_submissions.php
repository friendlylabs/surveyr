<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The response's number in its form, and its archiving. */
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->unsignedInteger('number')->nullable()->after('form_id');
            $table->timestamp('archived_at')->nullable()->after('meta');
        });

        DB::table('submissions')->select('form_id')->distinct()->pluck('form_id')->each(function (int $formId) {
            $number = 0;
            DB::table('submissions')->where('form_id', $formId)->orderBy('id')->pluck('id')
                ->each(function (int $id) use (&$number) {
                    DB::table('submissions')->where('id', $id)->update(['number' => ++$number]);
                });
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->unique(['form_id', 'number']);
            $table->index(['form_id', 'archived_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropUnique(['form_id', 'number']);
            $table->dropIndex(['form_id', 'archived_at']);
            $table->dropColumn(['number', 'archived_at']);
        });
    }
};
