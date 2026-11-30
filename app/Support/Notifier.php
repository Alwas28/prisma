<?php

namespace App\Support;

use App\Enums\MemberStatus;
use App\Enums\OutputValidationStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\VerificationResult;
use App\Models\Announcement;
use App\Models\GrantCall;
use App\Models\GrantDisbursement;
use App\Models\GrantOutput;
use App\Models\GrantReport;
use App\Models\MonitoringVisit;
use App\Models\Proposal;
use App\Models\ProposalMember;
use App\Models\ResearchRecord;
use App\Models\ReviewAssignment;
use App\Models\Role;
use App\Models\TktAssessment;
use App\Models\User;
use App\Notifications\SimhitNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Menyusun dan mengirim notifikasi untuk setiap peristiwa alur hibah.
 * Penerima nonaktif dan pelaku aksi itu sendiri tidak diberi notifikasi.
 */
class Notifier
{
    // ── Tim proposal ─────────────────────────────────────────────

    public static function memberInvited(ProposalMember $member): void
    {
        $proposal = $member->proposal;

        self::send($member->user, new SimhitNotification(
            'proposal.member_invited',
            'Undangan anggota tim',
            "{$proposal->leader->name} mengundang Anda menjadi anggota tim proposal \"{$proposal->title}\". Mohon konfirmasi kesediaan Anda.",
            self::path('proposals.show', $proposal),
            'fa-user-plus',
        ));
    }

    public static function memberResponded(Proposal $proposal, User $member, bool $accepted): void
    {
        self::send($proposal->leader, new SimhitNotification(
            'proposal.member_responded',
            $accepted ? 'Anggota menerima undangan' : 'Anggota menolak undangan',
            "{$member->name} ".($accepted ? 'bersedia bergabung' : 'menolak bergabung')." dalam tim proposal \"{$proposal->title}\".",
            self::path('proposals.edit', ['proposal' => $proposal, 'step' => 'tim']),
            $accepted ? 'fa-user-check' : 'fa-user-xmark',
            $accepted ? 'green' : 'red',
            sendMail: false,
        ));
    }

    // ── Pengajuan & verifikasi ───────────────────────────────────

    public static function proposalSubmitted(Proposal $proposal, bool $resubmission = false): void
    {
        self::send(self::staff(), new SimhitNotification(
            $resubmission ? 'proposal.resubmitted' : 'proposal.submitted',
            $resubmission ? 'Proposal diajukan ulang' : 'Proposal baru masuk',
            "{$proposal->code} \"{$proposal->title}\" oleh {$proposal->leader->name} ".($resubmission ? 'diajukan ulang setelah perbaikan' : 'menunggu verifikasi administrasi').'.',
            self::path('admin.verifications.show', $proposal),
            'fa-inbox',
            'blue',
            sendMail: false,
        ));
    }

    public static function verificationDecided(Proposal $proposal, VerificationResult $result, ?string $notes): void
    {
        $message = match ($result) {
            VerificationResult::Eligible => "Proposal {$proposal->code} lolos verifikasi administrasi dan masuk tahap penilaian substansi.",
            VerificationResult::NeedsRevision => "Proposal {$proposal->code} dikembalikan untuk diperbaiki. Catatan LPPM: {$notes}",
            VerificationResult::Ineligible => "Proposal {$proposal->code} dinyatakan tidak memenuhi syarat administrasi. Catatan LPPM: {$notes}",
        };

        self::send(self::team($proposal), new SimhitNotification(
            'verification.decided',
            "Hasil verifikasi: {$result->label()}",
            $message,
            self::path('proposals.show', $proposal),
            'fa-clipboard-check',
            match ($result) {
                VerificationResult::Eligible => 'green',
                VerificationResult::NeedsRevision => 'amber',
                VerificationResult::Ineligible => 'red',
            },
        ));
    }

    // ── Reviewer ─────────────────────────────────────────────────

    public static function reviewerAssigned(ReviewAssignment $assignment): void
    {
        self::send($assignment->reviewer, new SimhitNotification(
            'review.assigned',
            'Tugas penilaian baru',
            "Anda ditugaskan menilai proposal {$assignment->proposal->code} \"{$assignment->proposal->title}\". Mohon nyatakan bebas konflik kepentingan sebelum menilai.",
            self::path('reviews.show', $assignment),
            'fa-user-check',
        ));
    }

    public static function reviewerUnassigned(Proposal $proposal, User $reviewer): void
    {
        self::send($reviewer, new SimhitNotification(
            'review.unassigned',
            'Penugasan penilaian dicabut',
            "Penugasan Anda sebagai reviewer proposal {$proposal->code} telah dicabut oleh LPPM.",
            self::path('reviews.index'),
            'fa-user-minus',
            'gray',
        ));
    }

    public static function reviewReopened(ReviewAssignment $assignment, string $reason): void
    {
        self::send($assignment->reviewer, new SimhitNotification(
            'review.reopened',
            'Penilaian dibuka kembali',
            "Penilaian Anda untuk proposal {$assignment->proposal->code} dibuka kembali oleh LPPM. Alasan: {$reason}",
            self::path('reviews.show', $assignment),
            'fa-rotate-left',
            'amber',
        ));
    }

    public static function reviewSubmitted(ReviewAssignment $assignment): void
    {
        self::send(self::staff(), new SimhitNotification(
            'review.submitted',
            'Penilaian reviewer masuk',
            "{$assignment->reviewer->name} telah mengirim penilaian proposal {$assignment->proposal->code}.",
            self::path('admin.reviews.show', $assignment->proposal),
            'fa-scale-balanced',
            'blue',
            sendMail: false,
        ));
    }

    public static function conflictDeclared(ReviewAssignment $assignment): void
    {
        self::send(self::staff(), new SimhitNotification(
            'review.conflict',
            'Reviewer menyatakan konflik kepentingan',
            "{$assignment->reviewer->name} menyatakan konflik kepentingan pada proposal {$assignment->proposal->code}. Silakan tugaskan reviewer pengganti.",
            self::path('admin.reviews.show', $assignment->proposal),
            'fa-triangle-exclamation',
            'red',
        ));
    }

    // ── TKT ──────────────────────────────────────────────────────

    public static function tktValidatorAssigned(TktAssessment $assessment): void
    {
        self::send($assessment->validator, new SimhitNotification(
            'tkt.validator_assigned',
            'Tugas validasi TKT baru',
            "Anda ditugaskan memvalidasi {$assessment->stage->label()} proposal {$assessment->proposal->code} \"{$assessment->proposal->title}\".",
            self::path('tkt.validations.show', $assessment),
            'fa-stamp',
        ));
    }

    public static function tktValidated(TktAssessment $assessment, bool $needsRevision, ?string $note): void
    {
        $proposal = $assessment->proposal;

        self::send(self::team($proposal), new SimhitNotification(
            $needsRevision ? 'tkt.revision_requested' : 'tkt.validated',
            $needsRevision ? "{$assessment->stage->label()} perlu revisi" : "{$assessment->stage->label()} tervalidasi",
            $needsRevision
                ? "Validator meminta revisi {$assessment->stage->label()} proposal {$proposal->code}. Catatan: {$note}"
                : "{$assessment->stage->label()} proposal {$proposal->code} divalidasi pada TKT {$assessment->validated_level}.",
            self::path('proposals.tkt', ['proposal' => $proposal, 'tahap' => $assessment->stage->value]),
            'fa-gauge-high',
            $needsRevision ? 'amber' : 'green',
        ));
    }

    public static function tktResubmitted(TktAssessment $assessment): void
    {
        self::send($assessment->validator, new SimhitNotification(
            'tkt.resubmitted',
            'Revisi TKT diajukan ulang',
            "Pengusul telah merevisi {$assessment->stage->label()} proposal {$assessment->proposal->code}. Mohon validasi ulang.",
            self::path('tkt.validations.show', $assessment),
            'fa-stamp',
            'blue',
        ));
    }

    // ── Pembukaan, penetapan & pengumuman ────────────────────────

    public static function callPublished(GrantCall $call): void
    {
        $lecturers = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', Role::DOSEN))
            ->get();

        self::send($lecturers, new SimhitNotification(
            'program.call_published',
            'Hibah baru dibuka',
            "{$call->name} telah dibuka. Lihat skema, pagu, dan jadwal pengajuan di menu Hibah Dibuka.",
            self::path('grants.open'),
            'fa-door-open',
            'green',
            key: "call-published:{$call->id}",
        ));
    }

    public static function resultsPublished(GrantCall $call): void
    {
        $call->proposals()
            ->with(['leader', 'members.user'])
            ->whereIn('status', [ProposalStatus::Approved, ProposalStatus::Rejected])
            ->get()
            ->each(function (Proposal $proposal) {
                $approved = $proposal->status === ProposalStatus::Approved;

                self::send(self::team($proposal), new SimhitNotification(
                    'decision.published',
                    $approved ? 'Selamat, proposal Anda didanai' : 'Hasil seleksi hibah',
                    $approved
                        ? "Proposal {$proposal->code} \"{$proposal->title}\" ditetapkan sebagai penerima hibah dengan dana Rp ".number_format((float) $proposal->approved_amount, 0, ',', '.').'. Tahap berikutnya: penandatanganan kontrak.'
                        : "Proposal {$proposal->code} \"{$proposal->title}\" belum dapat didanai pada seleksi ini. Lihat catatan hasil seleksi pada detail proposal.",
                    self::path('proposals.show', $proposal),
                    $approved ? 'fa-award' : 'fa-circle-info',
                    $approved ? 'green' : 'gray',
                ));
            });
    }

    /**
     * Kirim notifikasi pengumuman ke penerimanya, sekali saja per pengumuman.
     */
    public static function announcementPublished(Announcement $announcement, bool $withEmail): int
    {
        if ($announcement->notified_at !== null || ! $announcement->isPublished()) {
            return 0;
        }

        $sent = 0;
        $notification = new SimhitNotification(
            'announcement.published',
            $announcement->title,
            Str::limit(preg_replace('/\s+/', ' ', $announcement->body), 220),
            self::path('announcements.index').'#pengumuman-'.$announcement->id,
            'fa-bullhorn',
            sendMail: $withEmail,
        );

        $announcement->recipientsQuery()->chunkById(200, function ($users) use ($notification, &$sent) {
            self::send($users, $notification);
            $sent += $users->where('id', '!=', Auth::id())->count();
        });

        $announcement->forceFill(['notified_at' => now()])->save();

        return $sent;
    }

    // ── Pelaksanaan ──────────────────────────────────────────────

    public static function contractRecorded(Proposal $proposal): void
    {
        self::send(self::team($proposal), new SimhitNotification(
            'implementation.contract_saved',
            'Kontrak hibah dicatat',
            "Kontrak {$proposal->contract?->contract_number} untuk proposal {$proposal->code} telah dicatat. Pelaksanaan kegiatan dapat dimulai.",
            self::path('proposals.implementation', $proposal),
            'fa-file-contract',
            'green',
        ));
    }

    public static function reportSubmitted(GrantReport $report): void
    {
        $proposal = $report->proposal;

        self::send(self::staff(), new SimhitNotification(
            'implementation.report_submitted',
            "{$report->type->label()} masuk",
            "{$proposal->leader->name} mengajukan {$report->type->label()} untuk {$proposal->code}. Mohon dievaluasi.",
            self::path('admin.implementation.show', $proposal),
            'fa-file-lines',
            'blue',
            sendMail: false,
        ));
    }

    public static function reportEvaluated(GrantReport $report): void
    {
        $proposal = $report->proposal;
        $accepted = $report->status === ReportStatus::Accepted;

        self::send(self::team($proposal), new SimhitNotification(
            'implementation.report_evaluated',
            "{$report->type->label()}: {$report->status->label()}",
            $accepted
                ? "{$report->type->label()} proposal {$proposal->code} diterima LPPM."
                : "{$report->type->label()} proposal {$proposal->code} perlu diperbaiki. Rekomendasi: {$report->evaluation_recommendation}",
            self::path('proposals.implementation', $proposal),
            'fa-clipboard-check',
            $accepted ? 'green' : 'amber',
        ));
    }

    public static function outputValidated(GrantOutput $output): void
    {
        $proposal = $output->proposal;
        $valid = $output->validation_status === OutputValidationStatus::Valid;

        self::send(self::team($proposal), new SimhitNotification(
            'implementation.output_validated',
            $valid ? 'Luaran tervalidasi' : 'Luaran tidak valid',
            "Luaran \"{$output->title}\" pada {$proposal->code}: {$output->validation_status->label()}.".($output->validation_note ? " Catatan: {$output->validation_note}" : ''),
            self::path('proposals.implementation', $proposal),
            'fa-trophy',
            $valid ? 'green' : 'red',
            sendMail: ! $valid,
        ));
    }

    public static function disbursementRecorded(GrantDisbursement $disbursement): void
    {
        $proposal = $disbursement->proposal;

        self::send(self::team($proposal), new SimhitNotification(
            'implementation.disbursed',
            "Dana Tahap {$disbursement->tranche} dicairkan",
            'Dana hibah '.$proposal->code.' Tahap '.$disbursement->tranche.' sebesar Rp '.number_format((float) $disbursement->amount, 0, ',', '.')
                .' dicairkan pada '.$disbursement->disbursed_on->translatedFormat('d F Y').'.',
            self::path('proposals.implementation', $proposal),
            'fa-money-bill-transfer',
            'green',
        ));
    }

    public static function monitoringScheduled(MonitoringVisit $visit, bool $rescheduled = false): void
    {
        $proposal = $visit->proposal;
        $when = $visit->scheduled_at->translatedFormat('l, d F Y H:i');
        $where = $visit->location ? " di {$visit->location}" : '';

        self::send(self::team($proposal), new SimhitNotification(
            $rescheduled ? 'monitoring.rescheduled' : 'monitoring.scheduled',
            $rescheduled ? 'Jadwal monev diubah' : 'Jadwal monev ditetapkan',
            "Monev {$visit->method->label()} untuk {$proposal->code} dijadwalkan {$when}{$where}. Siapkan bukti kemajuan kegiatan.",
            self::path('proposals.implementation', $proposal),
            'fa-calendar-check',
            'blue',
        ));

        self::send($visit->evaluator, new SimhitNotification(
            $rescheduled ? 'monitoring.rescheduled' : 'monitoring.assigned',
            $rescheduled ? 'Jadwal monev diubah' : 'Tugas monev baru',
            "Anda ditugaskan sebagai evaluator monev {$proposal->code} \"{$proposal->title}\" pada {$when}{$where}.",
            self::path('monitoring.show', $visit),
            'fa-calendar-check',
        ));
    }

    public static function monitoringCancelled(MonitoringVisit $visit): void
    {
        $proposal = $visit->proposal;

        $message = "Monev {$proposal->code} pada {$visit->scheduled_at->translatedFormat('d F Y H:i')} dibatalkan. Alasan: {$visit->cancel_reason}";

        self::send(self::team($proposal), new SimhitNotification(
            'monitoring.cancelled', 'Jadwal monev dibatalkan', $message,
            self::path('proposals.implementation', $proposal), 'fa-calendar-xmark', 'gray',
        ));
        self::send($visit->evaluator, new SimhitNotification(
            'monitoring.cancelled', 'Jadwal monev dibatalkan', $message,
            self::path('monitoring.index'), 'fa-calendar-xmark', 'gray',
        ));
    }

    public static function monitoringCompleted(MonitoringVisit $visit): void
    {
        $proposal = $visit->proposal;

        self::send(self::team($proposal), new SimhitNotification(
            'monitoring.completed',
            'Hasil monev tersedia',
            "Hasil monev {$proposal->code}: {$visit->targetFitLabel()}.".($visit->recommendation ? ' Mohon tindak lanjuti rekomendasi evaluator.' : ''),
            self::path('proposals.implementation', $proposal),
            'fa-clipboard-check',
            $visit->target_fit === 'sesuai' ? 'green' : 'amber',
        ));
    }

    public static function monitoringFollowedUp(MonitoringVisit $visit): void
    {
        $proposal = $visit->proposal;

        $message = "{$proposal->leader->name} menanggapi rekomendasi monev {$proposal->code}.";

        self::send(self::staff(), new SimhitNotification(
            'monitoring.followed_up', 'Tindak lanjut monev', $message,
            self::path('admin.implementation.show', $proposal), 'fa-reply', 'blue', sendMail: false,
        ));

        if ($visit->evaluator && ! $visit->evaluator->isAdmin()) {
            self::send($visit->evaluator, new SimhitNotification(
                'monitoring.followed_up', 'Tindak lanjut monev', $message,
                self::path('monitoring.show', $visit), 'fa-reply', 'blue', sendMail: false,
            ));
        }
    }

    public static function grantClosed(Proposal $proposal): void
    {
        self::send(self::team($proposal), new SimhitNotification(
            'implementation.closed',
            'Hibah selesai',
            "Hibah {$proposal->code} \"{$proposal->title}\" telah ditutup LPPM. Terima kasih atas kontribusi Anda.",
            self::path('proposals.show', $proposal),
            'fa-flag-checkered',
            'green',
        ));
    }

    // ── Penerima ─────────────────────────────────────────────────

    /**
     * Ketua dan anggota yang sudah menerima undangan.
     *
     * @return Collection<int, User>
     */
    public static function team(Proposal $proposal): Collection
    {
        $proposal->loadMissing(['leader', 'members.user']);

        return collect([$proposal->leader])
            ->merge($proposal->members->where('status', MemberStatus::Accepted)->pluck('user'))
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * Petugas LPPM yang menangani verifikasi dan pelaksanaan; bila belum ada, Super Admin.
     *
     * @return Collection<int, User>
     */
    public static function staff(): Collection
    {
        foreach ([Role::ADMIN_LPPM, Role::SUPER_ADMIN] as $role) {
            $users = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('name', $role))
                ->get();

            if ($users->isNotEmpty()) {
                return $users;
            }
        }

        return collect();
    }

    /**
     * @param  User|Collection<int, User>|null  $recipients
     */
    /**
     * Rekam riset dosen ditolak LPPM (dengan alasan) agar diperbaiki.
     */
    public static function researchRecordRejected(ResearchRecord $record): void
    {
        self::send($record->user, new SimhitNotification(
            'research.record_rejected',
            'Rekam riset perlu diperbaiki',
            "\"{$record->title}\" ditolak LPPM. Alasan: {$record->verification_note}",
            self::path('research.profile'),
            'fa-circle-xmark',
            'red',
        ));
    }

    /**
     * Ringkasan rekam riset dosen yang baru diverifikasi LPPM (satu notifikasi per dosen).
     */
    public static function researchRecordsVerified(User $owner, int $count): void
    {
        self::send($owner, new SimhitNotification(
            'research.records_verified',
            'Rekam riset terverifikasi',
            "{$count} rekam riset Anda telah diverifikasi LPPM.",
            self::path('research.profile'),
            'fa-circle-check',
            'green',
            sendMail: false,
        ));
    }

    public static function send(User|Collection|null $recipients, SimhitNotification $notification, bool $includeActor = false): void
    {
        $actorId = Auth::id();

        $users = collect($recipients instanceof User ? [$recipients] : ($recipients ?? []))
            ->filter(fn ($user) => $user instanceof User && $user->is_active && ($includeActor || $user->id !== $actorId))
            ->unique('id')
            ->values();

        if ($users->isNotEmpty()) {
            Notification::send($users, $notification);
        }
    }

    /**
     * Tautan relatif agar tetap benar meskipun domain aplikasi berubah.
     */
    public static function path(string $route, mixed $parameters = []): string
    {
        return route($route, $parameters, false);
    }
}
