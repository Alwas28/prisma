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
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->nullable()->unique();
            $table->foreignId('grant_call_id')->constrained()->restrictOnDelete();
            $table->foreignId('grant_scheme_id')->constrained()->restrictOnDelete();
            $table->foreignId('leader_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 500);
            $table->text('summary')->nullable();
            $table->string('keywords')->nullable();
            $table->string('field_of_study')->nullable();
            $table->unsignedTinyInteger('duration_months')->nullable();
            $table->string('location')->nullable();
            $table->string('partner')->nullable();
            $table->unsignedTinyInteger('tkt_initial')->nullable();
            $table->unsignedTinyInteger('tkt_target')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['grant_call_id', 'leader_id']);
        });

        Schema::create('proposal_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('contribution')->nullable();
            $table->string('status', 20)->default('menunggu');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['proposal_id', 'user_id']);
        });

        Schema::create('proposal_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('section_key', 40);
            $table->longText('content')->nullable();
            $table->timestamps();

            $table->unique(['proposal_id', 'section_key']);
        });

        Schema::create('proposal_budget_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30);
            $table->string('description');
            $table->decimal('volume', 10, 2);
            $table->string('unit', 30);
            $table->decimal('unit_cost', 15, 2);
            $table->timestamps();
        });

        Schema::create('proposal_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['proposal_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposal_documents');
        Schema::dropIfExists('proposal_budget_items');
        Schema::dropIfExists('proposal_sections');
        Schema::dropIfExists('proposal_members');
        Schema::dropIfExists('proposals');
    }
};
