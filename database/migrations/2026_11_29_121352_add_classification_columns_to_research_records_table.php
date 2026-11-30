<?php

use App\Enums\FundingCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('research_records', function (Blueprint $table) {
            $table->unsignedSmallInteger('year_end')->nullable()->after('year');
            $table->string('ipr_status', 20)->nullable()->after('ipr_number');
            $table->date('ipr_date')->nullable()->after('ipr_status');
            $table->string('funding_category', 30)->nullable()->after('funding_source')->index();
            $table->string('scope', 20)->nullable()->after('funding_category');
            $table->foreignId('parent_id')->nullable()->after('user_id')->constrained('research_records')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('verified_by');
            $table->text('verification_note')->nullable()->after('rejected_at');
        });

        // Petakan sumber dana teks bebas pada data lama ke kategori & lingkup.
        DB::table('research_records')
            ->whereIn('type', ['penelitian', 'pengabdian'])
            ->whereNotNull('funding_source')
            ->orderBy('id')
            ->each(function (object $record) {
                $category = FundingCategory::guess($record->funding_source);

                if ($category) {
                    DB::table('research_records')->where('id', $record->id)->update([
                        'funding_category' => $category->value,
                        'scope' => $category->defaultScope()->value,
                    ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('research_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropIndex(['funding_category']);
            $table->dropColumn(['year_end', 'ipr_status', 'ipr_date', 'funding_category', 'scope', 'rejected_at', 'verification_note']);
        });
    }
};
