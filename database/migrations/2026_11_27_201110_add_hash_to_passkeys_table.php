<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A public hash on passkeys. */
    public function up(): void
    {
        Schema::table('passkeys', function (Blueprint $table) {
            $table->char('hash', 20)->nullable()->after('id')->comment('public route key, used in urls in place of the id');
        });

        DB::table('passkeys')->whereNull('hash')->orderBy('id')->each(function (object $passkey) {
            DB::table('passkeys')->where('id', $passkey->id)->update(['hash' => bin2hex(random_bytes(10))]);
        });

        Schema::table('passkeys', function (Blueprint $table) {
            $table->unique('hash');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('passkeys', function (Blueprint $table) {
            $table->dropUnique(['hash']);
            $table->dropColumn('hash');
        });
    }
};
