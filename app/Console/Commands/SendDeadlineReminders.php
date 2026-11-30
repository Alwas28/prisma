<?php

namespace App\Console\Commands;

use App\Enums\GrantStage;
use App\Enums\MonitoringStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\ReviewAssignmentStatus;
use App\Enums\TktAssessmentStage;
use App\Enums\TktAssessmentStatus;
use App\Models\GrantCall;
use App\Models\GrantCallStage;
use App\Models\MonitoringVisit;
use App\Models\Proposal;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\SimhitNotification;
use App\Support\Notifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Pengingat tenggat (dijalankan harian oleh scheduler) beberapa hari sebelum tahap berakhir
 * (bawaan H-3 dan H-1, dapat diubah di Pengaturan),
 * untuk pengajuan proposal, penilaian reviewer, validasi TKT awal, laporan kemajuan, dan laporan akhir.
 */
#[Signature('simhit:send-reminders')]
#[Description('Kirim pengingat tenggat tahapan hibah (hari pengingat diatur di Pengaturan)')]
class SendDeadlineReminders extends Command
{
    private int $sent = 0;

    public function handle(): int
    {
        $calls = GrantCall::query()->where('is_published', true)->with('stages')->get();

        foreach ($calls as $call) {
            $this->remindDraftProposals($call);
            $this->remindReviewers($call);
            $this->remindTktValidators($call);
            $this->remindReports($call, ReportType::Progress);
            $this->remindReports($call, ReportType::Final);
        }

        $this->remindMonitoringVisits();

        $this->info("{$this->sent} pengingat dikirim.");

        return self::SUCCESS;
    }

    /**
     * Pengingat jadwal monev untuk ketua pengusul dan evaluator.
     */
    private function remindMonitoringVisits(): void
    {
        $days = Setting::reminderDays();

        MonitoringVisit::query()
            ->with(['proposal.leader', 'evaluator'])
            ->where('status', MonitoringStatus::Scheduled)
            ->whereDate('scheduled_at', '>=', today())
            ->whereDate('scheduled_at', '<=', today()->addDays(max($days)))
            ->get()
            ->each(function (MonitoringVisit $visit) use ($days) {
                $daysLeft = (int) today()->diffInDays($visit->scheduled_at->copy()->startOfDay(), false);

                if (! in_array($daysLeft, $days, true)) {
                    return;
                }

                $when = $visit->scheduled_at->translatedFormat('l, d F Y H:i').($visit->location ? " di {$visit->location}" : '');
                $this->remind(
                    $visit->proposal->leader,
                    "monitoring:{$visit->id}:leader:{$visit->scheduled_at->toDateString()}:{$daysLeft}",
                    'Pengingat jadwal monev',
                    "Monev {$visit->proposal->code} dijadwalkan {$when} ({$daysLeft} hari lagi).",
                    Notifier::path('proposals.implementation', $visit->proposal),
                );
                $this->remind(
                    $visit->evaluator,
                    "monitoring:{$visit->id}:evaluator:{$visit->scheduled_at->toDateString()}:{$daysLeft}",
                    'Pengingat jadwal monev',
                    "Anda dijadwalkan sebagai evaluator monev {$visit->proposal->code} pada {$when} ({$daysLeft} hari lagi).",
                    Notifier::path('monitoring.show', $visit),
                );
            });
    }

    private function remindDraftProposals(GrantCall $call): void
    {
        $this->whenDue($call->stage(GrantStage::Submission), function (int $daysLeft, GrantCallStage $stage) use ($call) {
            $call->proposals()
                ->with('leader')
                ->whereIn('status', [ProposalStatus::Draft, ProposalStatus::Returned])
                ->get()
                ->each(fn (Proposal $proposal) => $this->remind(
                    $proposal->leader,
                    "submission:{$proposal->id}:{$stage->end_date->toDateString()}:{$daysLeft}",
                    'Batas pengajuan proposal',
                    "Proposal \"{$proposal->title}\" belum diajukan. Batas pengajuan {$this->deadline($stage, $daysLeft)}.",
                    Notifier::path('proposals.edit', $proposal),
                ));
        });
    }

    private function remindReviewers(GrantCall $call): void
    {
        $this->whenDue($call->stage(GrantStage::Review), function (int $daysLeft, GrantCallStage $stage) use ($call) {
            $call->proposals()
                ->with(['reviewAssignments' => fn ($query) => $query->whereIn('status', [ReviewAssignmentStatus::Assigned, ReviewAssignmentStatus::InProgress])->with('reviewer')])
                ->where('status', ProposalStatus::Review)
                ->get()
                ->flatMap->reviewAssignments
                ->each(fn ($assignment) => $this->remind(
                    $assignment->reviewer,
                    "review:{$assignment->id}:{$stage->end_date->toDateString()}:{$daysLeft}",
                    'Batas penilaian proposal',
                    "Penilaian proposal {$assignment->proposal->code} belum dikirim. Batas penilaian {$this->deadline($stage, $daysLeft)}.",
                    Notifier::path('reviews.show', $assignment),
                ));
        });
    }

    private function remindTktValidators(GrantCall $call): void
    {
        $this->whenDue($call->stage(GrantStage::Review), function (int $daysLeft, GrantCallStage $stage) use ($call) {
            $call->proposals()
                ->with(['tktAssessments' => fn ($query) => $query
                    ->where('stage', TktAssessmentStage::Initial)
                    ->where('status', TktAssessmentStatus::Submitted)
                    ->whereNotNull('validator_id')
                    ->with('validator')])
                ->where('status', ProposalStatus::Review)
                ->get()
                ->each(fn (Proposal $proposal) => $proposal->tktAssessments->each(fn ($assessment) => $this->remind(
                    $assessment->validator,
                    "tkt:{$assessment->id}:{$stage->end_date->toDateString()}:{$daysLeft}",
                    'Batas validasi TKT',
                    "Validasi {$assessment->stage->label()} proposal {$proposal->code} belum selesai. Penilaian berakhir {$this->deadline($stage, $daysLeft)}.",
                    Notifier::path('tkt.validations.show', $assessment),
                )));
        });
    }

    private function remindReports(GrantCall $call, ReportType $type): void
    {
        [$stageCase, $fallback] = $type->stages();

        $this->whenDue($call->stage($stageCase) ?? $call->stage($fallback), function (int $daysLeft, GrantCallStage $stage) use ($call, $type) {
            $call->proposals()
                ->with(['leader', 'reports'])
                ->where('status', ProposalStatus::Ongoing)
                ->get()
                ->filter(fn (Proposal $proposal) => ! in_array($proposal->report($type)?->status, [ReportStatus::Submitted, ReportStatus::Accepted], true))
                ->each(fn (Proposal $proposal) => $this->remind(
                    $proposal->leader,
                    "report:{$type->value}:{$proposal->id}:{$stage->end_date->toDateString()}:{$daysLeft}",
                    "Batas {$type->label()}",
                    "{$type->label()} untuk {$proposal->code} belum diajukan. Batas pengumpulan {$this->deadline($stage, $daysLeft)}.",
                    Notifier::path('proposals.implementation', $proposal),
                ));
        });
    }

    /**
     * Jalankan $callback bila sisa hari sebelum tahap berakhir termasuk hari pengingat.
     *
     * @param  callable(int, GrantCallStage): void  $callback
     */
    private function whenDue(?GrantCallStage $stage, callable $callback): void
    {
        if (! $stage) {
            return;
        }

        $daysLeft = (int) today()->diffInDays($stage->end_date->copy()->startOfDay(), false);

        if (in_array($daysLeft, Setting::reminderDays(), true)) {
            $callback($daysLeft, $stage);
        }
    }

    private function deadline(GrantCallStage $stage, int $daysLeft): string
    {
        return "{$stage->end_date->translatedFormat('d F Y')} ({$daysLeft} hari lagi)";
    }

    private function remind(?User $user, string $key, string $title, string $message, string $path): void
    {
        $key = "reminder:{$key}";

        if (! $user || DatabaseNotification::query()->where('notifiable_id', $user->id)->where('data->key', $key)->exists()) {
            return;
        }

        Notifier::send($user, new SimhitNotification('reminder', $title, $message, $path, 'fa-hourglass-half', 'amber', key: $key));
        $this->sent += (int) $user->is_active;
    }
}
