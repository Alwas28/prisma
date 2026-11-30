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
        Schema::create('tkt_instruments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('name');
            $table->string('field')->nullable();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('passing_threshold')->default(80);
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique(['code', 'version']);
        });

        Schema::create('tkt_indicators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tkt_instrument_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->unsignedSmallInteger('position')->default(0);
            $table->text('statement');
            $table->decimal('weight', 5, 2)->default(1);
            $table->boolean('requires_evidence')->default(false);
            $table->timestamps();

            $table->index(['tkt_instrument_id', 'level', 'position']);
        });

        Schema::create('tkt_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 20);
            $table->foreignId('tkt_instrument_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('calculated_level')->nullable();
            $table->unsignedTinyInteger('validated_level')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('validator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('validator_notes')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();

            $table->unique(['proposal_id', 'stage']);
        });

        Schema::create('tkt_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tkt_assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tkt_indicator_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('achievement');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['tkt_assessment_id', 'tkt_indicator_id']);
        });

        Schema::create('tkt_evidences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tkt_assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tkt_indicator_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            $table->string('description')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tkt_evidences');
        Schema::dropIfExists('tkt_responses');
        Schema::dropIfExists('tkt_assessments');
        Schema::dropIfExists('tkt_indicators');
        Schema::dropIfExists('tkt_instruments');
    }
};
