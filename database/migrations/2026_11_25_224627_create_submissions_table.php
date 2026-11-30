<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A form's responses, and their answers in a table of their own so the responses table stays narrow. */
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls in place of the id');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number')->comment('its place in the form: 1, 2, 3 ...');
            $table->string('client_id', 64)->nullable()->comment('the id an API client gave it, so sending it again doesn\'t store it twice');
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->json('meta')->nullable()->comment('language, time taken');
            $table->string('flag', 16)->nullable()->comment('the key of a flag in the form\'s group');
            $table->foreignId('flagged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('flagged_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['form_id', 'number']);
            $table->unique(['form_id', 'client_id']);
            $table->index(['form_id', 'created_at']);
            $table->index(['form_id', 'archived_at']);
            $table->index(['form_id', 'flag']);
        });

        Schema::create('submission_payloads', function (Blueprint $table) {
            $table->foreignId('submission_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('data')->comment('the answers, keyed by question name, as SurveyJS gives them');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('submission_payloads');
        Schema::dropIfExists('submissions');
    }
};
