<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The audit trail: who did what, to what, when and from where. */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls in place of the id');
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete()->comment('null: the install or an account, not a workspace');
            $table->string('event', 60)->comment('App\Support\AuditEvents');
            $table->string('actor_type', 20)->comment('user, integration or system');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 255)->nullable()->comment('as it was then');
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 255)->nullable()->comment('as it was then');
            $table->json('properties')->nullable()->comment('what changed, and anything else worth knowing');
            $table->string('via', 10)->comment('web, api or console');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['workspace_id', 'created_at']);
            $table->index(['actor_type', 'actor_id']);
            $table->index(['subject_type', 'subject_id']);
            $table->index('event');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
