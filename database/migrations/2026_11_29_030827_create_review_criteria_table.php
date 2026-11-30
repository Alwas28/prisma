<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('review_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grant_scheme_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('weight');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('review_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('ditugaskan')->index();
            $table->text('conflict_note')->nullable();
            $table->timestamp('declared_at')->nullable();
            $table->string('recommendation', 30)->nullable();
            $table->decimal('recommended_amount', 15, 2)->nullable();
            $table->text('general_comment')->nullable();
            $table->decimal('total_score', 6, 2)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->text('reopen_reason')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();

            $table->unique(['proposal_id', 'reviewer_id']);
        });

        Schema::create('review_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_criterion_id')->nullable()->constrained('review_criteria')->nullOnDelete();
            $table->string('criterion_name');
            $table->unsignedTinyInteger('weight');
            $table->unsignedTinyInteger('score')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['review_assignment_id', 'review_criterion_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('review_scores');
        Schema::dropIfExists('review_assignments');
        Schema::dropIfExists('review_criteria');
    }
};
