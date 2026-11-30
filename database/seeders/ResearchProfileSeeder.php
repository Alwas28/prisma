<?php

namespace Database\Seeders;

use App\Enums\FundingCategory;
use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\ResearcherProfile;
use App\Models\ResearchRecord;
use App\Models\User;
use Database\Factories\ResearcherProfileFactory;
use Illuminate\Database\Seeder;

/**
 * Contoh profil riset: identitas peneliti akun demo dan beberapa rekam riset.
 * Akun anggota@ sengaja dibiarkan belum lengkap untuk memperlihatkan peringatan kelengkapan.
 */
class ResearchProfileSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['dosen', 'reviewer', 'validator', 'pimpinan', 'dosen4', 'dosen5'] as $account) {
            $user = User::where('email', "{$account}@umkendari.ac.id")->first();

            if ($user && ! $user->hasCompleteResearchIdentifiers()) {
                $user->researcherProfile()->updateOrCreate([], ResearcherProfile::factory()->raw([
                    'user_id' => $user->id,
                    'orcid' => ResearcherProfileFactory::orcid(),
                ]));
            }
        }

        // Lengkapi kepakaran contoh untuk profil yang belum memilikinya.
        ResearcherProfile::query()->whereNull('expertise')->whereNotNull('orcid')->get()->each(function (ResearcherProfile $profile) {
            $sample = ResearcherProfile::factory()->raw();
            $profile->update(array_intersect_key($sample, array_flip(['functional_position', 'field_of_study', 'expertise'])));
        });

        if ($anggota = User::where('email', 'anggota@umkendari.ac.id')->first()) {
            $anggota->researcherProfile()->firstOrCreate([], ['sinta_id' => '6098765']);
        }

        $dosen = User::where('email', 'dosen@umkendari.ac.id')->first();
        if (! $dosen || $dosen->researchRecords()->exists()) {
            return;
        }

        $records = [
            [ResearchRecordType::Article, ResearchRecordSource::OpenAlex, 'Rancang Bangun Sistem Monitoring Kualitas Air Tambak Berbasis IoT', 2025, 'Jurnal Teknologi dan Sistem Komputer', '10.14710/jtsiskom.2025.0001', null, 2, 12],
            [ResearchRecordType::Article, ResearchRecordSource::Scholar, 'Analisis Kinerja Jaringan Sensor Nirkabel pada Lingkungan Pesisir', 2024, 'Jurnal Nasional Teknik Elektro', null, null, 3, 5],
            [ResearchRecordType::Proceeding, ResearchRecordSource::Manual, 'Prototype of Low-Cost Water Quality Sensor for Smallholder Shrimp Farms', 2024, 'International Conference on Smart Technology', null, null, null, 1],
        ];

        foreach ($records as [$type, $source, $title, $year, $venue, $doi, $quartile, $sintaRank, $citations]) {
            $dosen->researchRecords()->create([
                'type' => $type, 'source' => $source, 'title' => $title, 'year' => $year, 'venue' => $venue,
                'doi' => $doi, 'quartile' => $quartile, 'sinta_rank' => $sintaRank, 'citations' => $citations,
                'authors' => $dosen->name,
            ]);
        }

        $dosen->researchRecords()->create([
            'type' => ResearchRecordType::IntellectualProperty, 'source' => ResearchRecordSource::Manual,
            'title' => 'Program Komputer Aplikasi Pemantauan Tambak', 'year' => 2025, 'ipr_kind' => 'hak_cipta',
            'ipr_number' => 'EC00202512345', 'ipr_status' => 'terdaftar', 'ipr_date' => '2025-03-14',
            'venue' => 'Universitas Muhammadiyah Kendari', 'authors' => $dosen->name,
        ]);

        $dosen->researchRecords()->create([
            'type' => ResearchRecordType::Research, 'source' => ResearchRecordSource::Manual,
            'title' => 'Sistem Peringatan Dini Kualitas Air untuk Budidaya Udang Vaname', 'year' => 2024, 'year_end' => 2025,
            'venue' => 'Penelitian Dosen Pemula', 'role' => 'ketua', 'funding_category' => FundingCategory::Kemdiktisaintek,
            'funding_source' => 'DRTPM', 'funding_amount' => 18_500_000,
        ])->forceFill(['verified_at' => now(), 'verified_by' => User::where('email', 'lppm@umkendari.ac.id')->value('id')])->save();

        ResearchRecord::query()->whereNull('quartile')->where('title', 'like', 'Rancang Bangun%')->update(['quartile' => 'Q3']);
    }
}
