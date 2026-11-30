<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A report's forms. */
    public function up(): void
    {
        Schema::create('report_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->string('alias', 40)->comment('the form\'s name in SurveyQL queries');
            $table->json('filters')->nullable()->comment('App\Support\SubmissionFilters shape: from, to, rules');
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['report_id', 'form_id']);
            $table->unique(['report_id', 'alias']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('report_forms');
    }
};
