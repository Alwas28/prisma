<?php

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
        Schema::create('research_record_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_record_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('note', 150)->nullable();
            $table->string('path');
            $table->string('original_name');
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Pindahkan bukti tunggal lama menjadi dokumen pendukung.
        DB::table('research_records')->whereNotNull('evidence_path')->orderBy('id')->each(function (object $record) {
            DB::table('research_record_documents')->insert([
                'research_record_id' => $record->id,
                'type' => $record->type === 'hki' ? 'sertifikat' : 'lainnya',
                'path' => $record->evidence_path,
                'original_name' => 'bukti-'.$record->id.'.'.pathinfo($record->evidence_path, PATHINFO_EXTENSION),
                'uploaded_by' => $record->user_id,
                'created_at' => $record->updated_at,
                'updated_at' => $record->updated_at,
            ]);
        });

        Schema::table('research_records', function (Blueprint $table) {
            $table->dropColumn('evidence_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('research_records', function (Blueprint $table) {
            $table->string('evidence_path')->nullable();
        });

        Schema::dropIfExists('research_record_documents');
    }
};
