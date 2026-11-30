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
        Schema::table('researcher_profiles', function (Blueprint $table) {
            $table->string('functional_position', 30)->nullable()->after('user_id');
            $table->string('field_of_study', 150)->nullable()->after('functional_position');
            $table->json('expertise')->nullable()->after('field_of_study');
            $table->text('bio')->nullable()->after('expertise');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('researcher_profiles', function (Blueprint $table) {
            $table->dropColumn(['functional_position', 'field_of_study', 'expertise', 'bio']);
        });
    }
};
