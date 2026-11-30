<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Forms, their spaces, and the people they're shared with. */
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls in place of the id');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->comment('owner')->constrained()->nullOnDelete();
            $table->foreignId('flag_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('description', 500)->nullable();
            $table->string('slug');
            $table->json('content')->nullable()->comment('the SurveyJS form definition');
            $table->unsignedInteger('revision')->default(0)->comment('how many times the content has been saved');
            $table->json('theme')->nullable();
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->text('access_code')->nullable()->comment('encrypted; respondents must enter it');
            $table->string('webhook_url', 2048)->nullable();
            $table->text('webhook_secret')->nullable()->comment('encrypted; signs each webhook request so the receiver can tell it came from here');
            $table->json('settings')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->index(['workspace_id', 'updated_at']);
        });

        Schema::create('form_space', function (Blueprint $table) {
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->primary(['form_id', 'space_id']);
            $table->index('space_id');
        });

        Schema::create('form_user', function (Blueprint $table) {
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['form_id', 'user_id']);
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('form_user');
        Schema::dropIfExists('form_space');
        Schema::dropIfExists('forms');
    }
};
