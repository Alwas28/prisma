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
        Schema::create('grant_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grant_period_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('grant_call_scheme', function (Blueprint $table) {
            $table->foreignId('grant_call_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grant_scheme_id')->constrained()->cascadeOnDelete();
            $table->decimal('budget_limit', 15, 2);
            $table->unsignedInteger('quota')->nullable();

            $table->primary(['grant_call_id', 'grant_scheme_id']);
        });

        Schema::create('grant_call_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grant_call_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 30);
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            $table->unique(['grant_call_id', 'stage']);
            $table->index(['stage', 'start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grant_call_stages');
        Schema::dropIfExists('grant_call_scheme');
        Schema::dropIfExists('grant_calls');
    }
};
