<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A Visualize tab's charts. */
    public function up(): void
    {
        Schema::create('visualization_charts', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 20)->unique()->comment('public route key, used in urls in place of the id');
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tab_id')->constrained('visualization_tabs')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('kind', 20)->comment('question | grouped');
            $table->string('title', 160)->nullable()->comment('shown in place of the question title');
            $table->json('rules')->comment('visual, sort, limit and what it charts, see App\Support\Analytics\ChartRules');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['tab_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visualization_charts');
    }
};
