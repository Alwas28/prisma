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
        Schema::create('research_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->index();
            $table->string('source', 20);
            $table->string('external_id', 100)->nullable();
            $table->string('title', 500);
            $table->unsignedSmallInteger('year')->nullable()->index();
            $table->text('authors')->nullable();
            $table->string('venue', 300)->nullable();
            $table->string('doi')->nullable()->index();
            $table->string('issn', 60)->nullable();
            $table->string('isbn', 40)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('quartile', 2)->nullable();
            $table->unsignedTinyInteger('sinta_rank')->nullable();
            $table->unsignedInteger('citations')->nullable();
            $table->string('ipr_kind', 30)->nullable();
            $table->string('ipr_number', 100)->nullable();
            $table->string('role', 10)->nullable();
            $table->string('funding_source', 150)->nullable();
            $table->decimal('funding_amount', 15, 2)->nullable();
            $table->string('evidence_path')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'source', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('research_records');
    }
};
