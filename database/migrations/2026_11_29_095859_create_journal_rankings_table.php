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
        Schema::create('journal_rankings', function (Blueprint $table) {
            $table->id();
            $table->char('issn', 8)->unique();
            $table->string('title', 300);
            $table->string('quartile', 2)->nullable();
            $table->decimal('sjr', 8, 3)->nullable();
            $table->unsignedSmallInteger('year');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_rankings');
    }
};
