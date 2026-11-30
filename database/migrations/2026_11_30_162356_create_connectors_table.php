<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Connectors (an email digest, a Google Sheets copy) and the forms each one follows. */
    public function up(): void
    {
        Schema::create('connectors', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls in place of the id');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()->comment('who made it');
            $table->string('type', 20)->comment('digest or sheets');
            $table->string('name', 80);
            $table->boolean('all_forms')->default(true)->comment('false: only the forms in connector_forms');
            $table->json('settings')->nullable()->comment('the type\'s own: a digest\'s schedule and recipients, a sheet\'s address');
            $table->text('secrets')->nullable()->comment('encrypted: a Google account\'s refresh token');
            $table->string('error', 500)->nullable()->comment('why the last run failed; null once one works');
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['type', 'workspace_id']);
        });

        Schema::create('connector_forms', function (Blueprint $table) {
            $table->foreignId('connector_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->json('state')->nullable()->comment('the type\'s own per form: a sheet tab and its columns');
            $table->primary(['connector_id', 'form_id']);
            $table->index('form_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('connector_forms');
        Schema::dropIfExists('connectors');
    }
};
