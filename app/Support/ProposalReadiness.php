<?php

namespace App\Support;

use App\Enums\ActivityType;
use App\Enums\MemberStatus;
use App\Enums\ProposalDocumentType;
use App\Enums\ProposalSection;
use App\Models\Proposal;
use App\Models\Setting;

/**
 * Memeriksa kelengkapan proposal per langkah pengisian sebelum dapat diajukan.
 */
class ProposalReadiness
{
    /**
     * Langkah pengisian proposal: kunci => [label, ikon].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function steps(Proposal $proposal): array
    {
        $steps = [
            'identitas' => ['Identitas', 'fa-id-card'],
            'tim' => ['Tim Pengusul', 'fa-users'],
            'substansi' => ['Substansi', 'fa-align-left'],
            'rab' => ['RAB', 'fa-coins'],
            'tkt' => ['TKT', 'fa-gauge-high'],
            'dokumen' => ['Dokumen', 'fa-paperclip'],
            'ajukan' => ['Ajukan', 'fa-paper-plane'],
        ];

        if (! $proposal->scheme->requires_tkt) {
            unset($steps['tkt']);
        }

        return $steps;
    }

    /**
     * Daftar masalah per langkah; langkah tanpa masalah dianggap lengkap.
     *
     * @return array<string, list<string>>
     */
    public static function issues(Proposal $proposal): array
    {
        $proposal->loadMissing([
            'scheme', 'leader.researcherProfile', 'call.schemes', 'call.stages', 'members', 'sections', 'budgetItems', 'documents',
            'tktAssessments.instrument.indicators', 'tktAssessments.responses', 'tktAssessments.evidences',
        ]);

        $issues = [
            'identitas' => self::identityIssues($proposal),
            'tim' => self::teamIssues($proposal),
            'substansi' => self::substanceIssues($proposal),
            'rab' => self::budgetIssues($proposal),
            'tkt' => self::tktIssues($proposal),
            'dokumen' => self::documentIssues($proposal),
            'ajukan' => $proposal->isSubmissionOpen() ? [] : ['Jadwal pengajuan/perbaikan pada pembukaan hibah ini sedang tidak dibuka.'],
        ];

        return array_intersect_key($issues, self::steps($proposal));
    }

    public static function isReady(Proposal $proposal): bool
    {
        return collect(self::issues($proposal))->flatten()->isEmpty();
    }

    /**
     * @return list<string>
     */
    private static function identityIssues(Proposal $proposal): array
    {
        $issues = [];

        if (mb_strlen(trim($proposal->title)) < 10) {
            $issues[] = 'Judul minimal 10 karakter.';
        }
        if (blank($proposal->summary)) {
            $issues[] = 'Ringkasan belum diisi.';
        }
        if (blank($proposal->keywords)) {
            $issues[] = 'Kata kunci belum diisi.';
        }
        if (blank($proposal->field_of_study)) {
            $issues[] = 'Bidang ilmu belum diisi.';
        }
        if (blank($proposal->duration_months)) {
            $issues[] = 'Durasi kegiatan belum diisi.';
        }
        if ($proposal->scheme->activity_type === ActivityType::CommunityService && blank($proposal->partner)) {
            $issues[] = 'Mitra wajib diisi untuk skema PkM.';
        }
        if (Setting::enabled('research_ids_required') && $proposal->leader && ! $proposal->leader->hasCompleteResearchIdentifiers()) {
            $missing = $proposal->leader->researcherProfile?->missingIdentifiers() ?? ['ORCID', 'ID SINTA', 'Scopus Author ID', 'Google Scholar'];
            $issues[] = 'Lengkapi identitas peneliti ketua di menu Profil Riset: '.implode(', ', $missing).'.';
        }

        return $issues;
    }

    /**
     * @return list<string>
     */
    private static function teamIssues(Proposal $proposal): array
    {
        $issues = [];

        if ($proposal->members->count() > $proposal->scheme->max_members) {
            $issues[] = "Jumlah anggota melebihi batas skema ({$proposal->scheme->max_members} orang).";
        }
        if ($proposal->members->contains('status', MemberStatus::Pending)) {
            $issues[] = 'Masih ada anggota yang belum menyetujui undangan.';
        }
        if ($proposal->members->contains('status', MemberStatus::Declined)) {
            $issues[] = 'Hapus anggota yang menolak undangan.';
        }

        return $issues;
    }

    /**
     * @return list<string>
     */
    private static function substanceIssues(Proposal $proposal): array
    {
        $contents = $proposal->sectionContents();

        return collect(ProposalSection::cases())
            ->filter(fn (ProposalSection $section) => $section->isRequired()
                && mb_strlen(trim(strip_tags($contents[$section->value] ?? ''))) < ProposalSection::MIN_LENGTH)
            ->map(fn (ProposalSection $section) => "{$section->label()} minimal ".ProposalSection::MIN_LENGTH.' karakter.')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private static function budgetIssues(Proposal $proposal): array
    {
        if ($proposal->budgetItems->isEmpty()) {
            return ['RAB belum memiliki komponen biaya.'];
        }

        $limit = $proposal->budgetLimit();

        if ($limit !== null && $proposal->budgetTotal() > $limit) {
            return ['Total RAB melebihi pagu maksimal Rp '.number_format($limit, 0, ',', '.').'.'];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private static function tktIssues(Proposal $proposal): array
    {
        $assessment = $proposal->initialTktAssessment();

        if (! $assessment) {
            return ['Pengukuran TKT awal belum diisi.'];
        }

        return $assessment->completionIssues($proposal->tkt_target);
    }

    /**
     * @return list<string>
     */
    private static function documentIssues(Proposal $proposal): array
    {
        $uploaded = $proposal->documents->pluck('type');

        return collect(ProposalDocumentType::forScheme($proposal->scheme))
            ->filter(fn (ProposalDocumentType $type) => $type->isRequiredFor($proposal->scheme) && ! $uploaded->contains($type))
            ->map(fn (ProposalDocumentType $type) => "{$type->label()} belum diunggah.")
            ->values()
            ->all();
    }
}
