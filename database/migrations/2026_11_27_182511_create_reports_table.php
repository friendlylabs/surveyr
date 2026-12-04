<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Reports. */
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls in place of the id');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()->comment('who started it');
            $table->string('title', 160);
            $table->string('description', 300)->nullable();
            $table->json('draft')->nullable()->comment('the document being edited (App\Support\Reports\Document)');
            $table->json('content')->nullable()->comment('the published document readers see');
            $table->timestamp('published_at')->nullable();
            $table->json('queries')->nullable()->comment('named SurveyQL expressions the text can use');
            $table->json('answers')->nullable()->comment('the text\'s query answers when it was published, for the public link');
            $table->char('share_key', 20)->nullable()->unique()->comment('the public link\'s key; null when it is off');
            $table->json('look')->nullable()->comment('the PDF\'s design: accent, cover pattern and its seed (App\Support\Reports\Look)');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
