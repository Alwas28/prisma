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
        Schema::table('proposals', function (Blueprint $table) {
            $table->decimal('approved_amount', 15, 2)->nullable()->after('submitted_at');
            $table->text('decision_note')->nullable()->after('approved_amount');
            $table->foreignId('decided_by')->nullable()->after('decision_note')->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable()->after('decided_by');
            $table->timestamp('completed_at')->nullable()->after('decided_at');
        });

        Schema::table('grant_calls', function (Blueprint $table) {
            $table->timestamp('results_published_at')->nullable()->after('is_published');
            $table->foreignId('results_published_by')->nullable()->after('results_published_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('grant_calls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('results_published_by');
            $table->dropColumn('results_published_at');
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['approved_amount', 'decision_note', 'decided_at', 'completed_at']);
        });
    }
};
