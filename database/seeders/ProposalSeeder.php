<?php

namespace Database\Seeders;

use App\Enums\BudgetCategory;
use App\Enums\MemberStatus;
use App\Enums\ProposalDocumentType;
use App\Enums\ProposalSection;
use App\Enums\ProposalStatus;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Enums\VerificationResult;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\ProposalVerification;
use App\Models\TktAssessment;
use App\Models\TktInstrument;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Proposal dummy pada pembukaan yang sedang menerima pengajuan:
 * satu draft milik dosen@ (anggota belum menyetujui) dan satu yang sudah diajukan.
 */
class ProposalSeeder extends Seeder
{
    public function run(): void
    {
        $call = GrantCall::where('name', 'like', '%2027 — Gelombang 1%')->with('period')->first();

        if (! $call) {
            return;
        }

        $dosen = User::where('email', 'dosen@umkendari.ac.id')->firstOrFail();
        $anggota = User::where('email', 'anggota@umkendari.ac.id')->firstOrFail();
        $dosen1 = User::where('email', 'dosen1@umkendari.ac.id')->firstOrFail();
        $dosen2 = User::where('email', 'dosen2@umkendari.ac.id')->firstOrFail();

        $draft = Proposal::updateOrCreate(['grant_call_id' => $call->id, 'leader_id' => $dosen->id], [
            'grant_scheme_id' => GrantScheme::where('code', 'PTK')->value('id'),
            'title' => 'Sistem Pemantauan Kualitas Air Tambak Berbasis IoT untuk Pembudidaya Udang di Kendari',
            'summary' => 'Penelitian ini mengembangkan prototipe sistem pemantauan kualitas air tambak berbasis sensor IoT.',
            'keywords' => 'IoT, kualitas air, tambak udang',
            'field_of_study' => 'Teknik Informatika',
            'duration_months' => 8,
            'tkt_initial' => 3,
            'tkt_target' => 5,
        ]);
        $draft->members()->updateOrCreate(['user_id' => $anggota->id], [
            'contribution' => 'Perancangan perangkat sensor',
            'status' => MemberStatus::Pending,
        ]);
        $this->fillSubstance($draft, partial: true);
        $draft->budgetItems()->delete();
        $draft->budgetItems()->createMany([
            ['category' => BudgetCategory::Materials, 'description' => 'Sensor pH, suhu, dan DO', 'volume' => 3, 'unit' => 'set', 'unit_cost' => 1_750_000],
            ['category' => BudgetCategory::DataCollection, 'description' => 'Transport survei lokasi tambak', 'volume' => 6, 'unit' => 'kali', 'unit_cost' => 250_000],
        ]);

        $submitted = Proposal::updateOrCreate(['grant_call_id' => $call->id, 'leader_id' => $dosen1->id], [
            'grant_scheme_id' => GrantScheme::where('code', 'PDP')->value('id'),
            'title' => 'Analisis Pemanfaatan Media Pembelajaran Digital pada Sekolah Dasar di Kota Kendari',
            'summary' => 'Penelitian deskriptif kuantitatif mengenai pemanfaatan media pembelajaran digital oleh guru SD.',
            'keywords' => 'media pembelajaran, sekolah dasar, digital',
            'field_of_study' => 'Pendidikan Guru Sekolah Dasar',
            'duration_months' => 8,
            'location' => 'Kota Kendari',
        ]);
        $submitted->members()->updateOrCreate(['user_id' => $dosen2->id], [
            'contribution' => 'Pengumpulan dan analisis data',
            'status' => MemberStatus::Accepted,
            'responded_at' => now(),
        ]);
        $this->fillSubstance($submitted);
        $submitted->budgetItems()->delete();
        $submitted->budgetItems()->createMany([
            ['category' => BudgetCategory::DataCollection, 'description' => 'Penggandaan dan distribusi kuesioner', 'volume' => 200, 'unit' => 'eksemplar', 'unit_cost' => 5_000],
            ['category' => BudgetCategory::DataAnalysis, 'description' => 'Lisensi perangkat lunak analisis', 'volume' => 1, 'unit' => 'paket', 'unit_cost' => 2_500_000],
            ['category' => BudgetCategory::Reporting, 'description' => 'Biaya publikasi jurnal nasional', 'volume' => 1, 'unit' => 'artikel', 'unit_cost' => 3_000_000],
        ]);
        foreach ([ProposalDocumentType::FullProposal, ProposalDocumentType::OriginalityStatement] as $type) {
            $path = "proposals/{$submitted->id}/{$type->value}-contoh.pdf";
            Storage::disk('local')->put($path, $this->dummyPdf($type->label()));
            $submitted->documents()->updateOrCreate(['type' => $type], [
                'path' => $path,
                'original_name' => "{$type->value}.pdf",
                'size' => Storage::disk('local')->size($path),
                'uploaded_by' => $dosen1->id,
            ]);
        }
        if (! $submitted->code) {
            $submitted->load('call.period', 'scheme')->markAsSubmitted();
        }

        $software = TktInstrument::where('code', 'TKT-SOFTWARE')->where('is_active', true)->first();
        $agriculture = TktInstrument::where('code', 'TKT-PERTANIAN')->where('is_active', true)->first();

        if (! $software || ! $agriculture) {
            return;
        }

        // Draft dosen@ (IoT tambak): instrumen Software, terisi sampai TKT 3.
        $this->seedAssessment($draft, $software, fullUpToLevel: 3, uploader: $dosen, withEvidence: false);

        // Proposal PKI dosen3@: lolos administrasi, TKT diajukan dan ditugaskan ke validator@.
        $dosen3 = User::where('email', 'dosen3@umkendari.ac.id')->firstOrFail();
        $reviewed = Proposal::updateOrCreate(['grant_call_id' => $call->id, 'leader_id' => $dosen3->id], [
            'grant_scheme_id' => GrantScheme::where('code', 'PKI')->value('id'),
            'title' => 'Prototipe Alat Pengering Rumput Laut Tenaga Surya untuk Petani Pesisir Konawe Selatan',
            'summary' => 'Pengembangan prototipe pengering rumput laut berbasis energi surya dengan kontrol suhu otomatis.',
            'keywords' => 'rumput laut, pengering surya, prototipe',
            'field_of_study' => 'Teknik Mesin',
            'duration_months' => 8,
            'location' => 'Konawe Selatan',
            'tkt_target' => 6,
        ]);
        $this->fillSubstance($reviewed);
        $reviewed->budgetItems()->delete();
        $reviewed->budgetItems()->create([
            'category' => BudgetCategory::Equipment, 'description' => 'Komponen kolektor surya dan sensor suhu', 'volume' => 1, 'unit' => 'paket', 'unit_cost' => 18_000_000,
        ]);
        $assessment = $this->seedAssessment($reviewed, $agriculture, fullUpToLevel: 4, uploader: $dosen3, withEvidence: true);

        if (! $reviewed->code) {
            $reviewed->load('call.period', 'scheme')->markAsSubmitted();
            $reviewed->verifications()->create([
                'verifier_id' => User::where('email', 'lppm@umkendari.ac.id')->value('id'),
                'result' => VerificationResult::Eligible,
                'checklist' => array_fill_keys(array_keys(ProposalVerification::CHECKLIST), true),
            ]);
            $reviewed->forceFill(['status' => ProposalStatus::Review])->save();
        }

        $assessment->forceFill([
            'status' => TktAssessmentStatus::Submitted,
            'submitted_at' => now(),
            'validator_id' => User::where('email', 'validator@umkendari.ac.id')->value('id'),
        ])->save();
    }

    /**
     * Isi jawaban TKT: level 1..$fullUpToLevel 100%, level berikutnya 40%, sisanya 0%.
     */
    private function seedAssessment(Proposal $proposal, TktInstrument $instrument, int $fullUpToLevel, User $uploader, bool $withEvidence): TktAssessment
    {
        $assessment = $proposal->tktAssessments()->firstOrCreate(
            ['stage' => TktAssessmentStage::Initial],
            ['tkt_instrument_id' => $instrument->id],
        );

        foreach ($instrument->indicators as $indicator) {
            $achievement = match (true) {
                $indicator->level <= $fullUpToLevel => 100,
                $indicator->level === $fullUpToLevel + 1 => 40,
                default => 0,
            };
            $assessment->responses()->updateOrCreate(['tkt_indicator_id' => $indicator->id], ['achievement' => $achievement]);

            if ($withEvidence && $indicator->position === 1 && $indicator->level <= $fullUpToLevel
                && ! $assessment->evidences()->where('tkt_indicator_id', $indicator->id)->exists()) {
                $path = "tkt/{$assessment->id}/{$indicator->id}-contoh.pdf";
                Storage::disk('local')->put($path, $this->dummyPdf("Bukti TKT indikator {$indicator->level}.{$indicator->position}"));
                $assessment->evidences()->create([
                    'tkt_indicator_id' => $indicator->id,
                    'path' => $path,
                    'original_name' => "bukti-{$indicator->level}-{$indicator->position}.pdf",
                    'size' => Storage::disk('local')->size($path),
                    'uploaded_by' => $uploader->id,
                ]);
            }
        }

        $level = $assessment->recalculate();
        $proposal->update(['tkt_initial' => $level, 'tkt_target' => $proposal->tkt_target ?? $level + 2]);

        return $assessment;
    }

    private function fillSubstance(Proposal $proposal, bool $partial = false): void
    {
        foreach (ProposalSection::cases() as $index => $section) {
            if ($partial && $index > 2) {
                break;
            }

            $proposal->sections()->updateOrCreate(['section_key' => $section->value], [
                'content' => str_repeat("Contoh isi bagian {$section->label()} untuk keperluan uji coba sistem. ", 4),
            ]);
        }
    }

    /**
     * PDF satu halaman minimal untuk data contoh.
     */
    private function dummyPdf(string $title): string
    {
        $text = 'Dokumen contoh: '.$title;
        $stream = "BT /F1 18 Tf 72 720 Td ({$text}) Tj ET";

        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
            .'4 0 obj<</Length '.strlen($stream).">>stream\n{$stream}\nendstream endobj\n"
            ."5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    }
}
