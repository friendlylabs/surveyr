<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Zones and their editors. */
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls and the public link in place of the id');
            $table->char('legacy_key', 32)->nullable()->unique()->comment('md5(legacy id): existing forms and the mobile app address zones by it');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()->comment('owner');
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->boolean('is_public')->default(true)->comment('served by the public link');
            $table->unsignedInteger('version')->default(1)->comment('bumped on every change; the public file and ETag follow it');
            $table->timestamps();
        });

        Schema::create('zone_user', function (Blueprint $table) {
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['zone_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zone_user');
        Schema::dropIfExists('zones');
    }
};
