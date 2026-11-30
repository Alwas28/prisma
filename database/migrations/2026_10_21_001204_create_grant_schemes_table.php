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
        Schema::create('grant_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('activity_type', 20)->index();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('duration_months')->default(12);
            $table->unsignedTinyInteger('max_members')->default(3);
            $table->boolean('requires_tkt')->default(false);
            $table->text('requirements')->nullable();
            $table->json('configuration')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grant_schemes');
    }
};
