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
        Schema::create('researcher_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('orcid', 19)->nullable();
            $table->string('sinta_id', 20)->nullable();
            $table->string('scopus_id', 20)->nullable();
            $table->boolean('has_no_scopus')->default(false);
            $table->string('scholar_id', 20)->nullable();
            $table->unsignedInteger('sinta_score')->nullable();
            $table->unsignedInteger('sinta_score_3yr')->nullable();
            $table->unsignedSmallInteger('h_index_scopus')->nullable();
            $table->unsignedSmallInteger('h_index_scholar')->nullable();
            $table->date('metrics_updated_on')->nullable();
            $table->json('synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('researcher_profiles');
    }
};
