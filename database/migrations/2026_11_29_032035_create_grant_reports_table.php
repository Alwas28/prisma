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
        Schema::create('grant_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('draft');
            $table->unsignedTinyInteger('progress_percent')->nullable();
            $table->text('activities')->nullable();
            $table->decimal('budget_used', 15, 2)->nullable();
            $table->text('obstacles')->nullable();
            $table->text('next_plan')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('financial_path')->nullable();
            $table->string('financial_name')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('evaluation_findings')->nullable();
            $table->text('evaluation_recommendation')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();

            $table->unique(['proposal_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grant_reports');
    }
};
