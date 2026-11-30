<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Integration keys (API keys made by a workspace's admins for a system) and the forms each may reach. */
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls in place of the id');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()->comment('who made it');
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->json('abilities')->comment('App\Support\Api\Abilities, given to its token');
            $table->boolean('all_forms')->default(true)->comment('false: only the forms in integration_forms');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('integration_forms', function (Blueprint $table) {
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->primary(['integration_id', 'form_id']);
            $table->index('form_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('integration_forms');
        Schema::dropIfExists('integrations');
    }
};
