<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Images used in a form itself (a logo, a background, a picture in a question), kept in the public asset storage. */
    public function up(): void
    {
        Schema::create('form_assets', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key: the image is served at /form/{form}/assets/{hash}');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 20)->comment('where it is kept: local, s3 or r2');
            $table->string('path')->comment('its key in that storage');
            $table->string('name')->comment('the file name it was uploaded with');
            $table->string('type', 150)->comment('its media type');
            $table->unsignedBigInteger('size')->comment('bytes');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('form_assets');
    }
};
