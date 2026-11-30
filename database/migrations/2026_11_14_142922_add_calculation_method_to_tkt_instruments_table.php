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
        Schema::table('tkt_instruments', function (Blueprint $table) {
            $table->string('calculation_method', 30)->default('berurutan')->after('passing_threshold');
            $table->string('source_file')->nullable()->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tkt_instruments', function (Blueprint $table) {
            $table->dropColumn(['calculation_method', 'source_file']);
        });
    }
};
