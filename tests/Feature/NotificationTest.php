<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\ProposalStatus;
use App\Enums\ReviewAssignmentStatus;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\ProposalVerification;
use App\Models\ReviewAssignment;
use App\Models\ReviewCriterion;
use App\Models\Role;
use App\Models\User;
use App\Notifications\SimhitNotification;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, array{0: string, 1: string}>  $schedule
     */
    private function proposal(ProposalStatus $status, array $schedule): Proposal
    {
        $scheme = GrantScheme::factory()->create();
        foreach (ReviewCriterion::BLUEPRINT_DEFAULTS as $position => $criterion) {
            $scheme->criteria()->create([...$criterion, 'position' => $position + 1]);
        }

        $call = GrantCall::factory()
            ->hasAttached($scheme, ['budget_limit' => 20_000_000], 'schemes')
            ->withSchedule($schedule)
            ->create();

        return Proposal::factory()->complete()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => User::factory()->withRole(Role::DOSEN)->create()->id,
            'status' => $status,
            'submitted_at' => now()->subDays(3),
            'code' => 'PDP-2027-'.fake()->unique()->numerify('####'),
        ]);
    }

    private function member(Proposal $proposal, MemberStatus $status): User
    {
        $user = User::factory()->withRole(Role::DOSEN)->create();
        $proposal->members()->create(['user_id' => $user->id, 'contribution' => 'Analisis data', 'status' => $status]);

        return $user;
    }

    public function test_verification_result_notifies_the_leader_and_accepted_members_only(): void
    {
        Notification::fake();
        $proposal = $this->proposal(ProposalStatus::Submitted, [
            'pengajuan' => [now()->subDays(20)->toDateString(), now()->subDays(2)->toDateString()],
            'verifikasi' => [now()->subDay()->toDateString(), now()->addDays(5)->toDateString()],
        ]);
        $accepted = $this->member($proposal, MemberStatus::Accepted);
        $pending = $this->member($proposal, MemberStatus::Pending);
        $admin = User::factory()->withRole(Role::ADMIN_LPPM)->create();

        $this->actingAs($admin);
        Volt::test('admin.verifications.show', ['proposal' => $proposal])
            ->set('checklist', array_fill_keys(array_keys(ProposalVerification::CHECKLIST), true))
            ->set('result', 'perbaikan')
            ->set('notes', 'Lengkapi surat pernyataan.')
            ->call('verify')
            ->assertHasNoErrors();

        $matches = fn (SimhitNotification $notification) => $notification->kind === 'verification.decided'
            && str_contains($notification->message, 'Lengkapi surat pernyataan.')
            && $notification->path === route('proposals.show', $proposal, false);

        Notification::assertSentTo($proposal->leader, SimhitNotification::class, $matches);
        Notification::assertSentTo($accepted, SimhitNotification::class, $matches);
        Notification::assertNotSentTo([$pending, $admin], SimhitNotification::class);
    }

    public function test_reviewer_assignment_is_stored_in_app_and_emailed_when_allowed(): void
    {
        Notification::fake();
        $proposal = $this->proposal(ProposalStatus::Review, [
            'penilaian' => [now()->subDay()->toDateString(), now()->addDays(10)->toDateString()],
        ]);
        $reviewer = User::factory()->withRole(Role::REVIEWER)->create();
        $quietReviewer = User::factory()->withRole(Role::REVIEWER)->create(['notify_by_email' => false]);

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('admin.reviews.show', ['proposal' => $proposal])
            ->set('reviewerId', (string) $reviewer->id)->call('assign')
            ->set('reviewerId', (string) $quietReviewer->id)->call('assign')
            ->assertHasNoErrors();

        Notification::assertSentTo($reviewer, SimhitNotification::class,
            fn (SimhitNotification $notification, array $channels) => $notification->kind === 'review.assigned' && $channels === ['database', 'mail']);
        Notification::assertSentTo($quietReviewer, SimhitNotification::class,
            fn (SimhitNotification $notification, array $channels) => $channels === ['database']);
    }

    public function test_results_publication_notifies_each_team_but_not_inactive_users(): void
    {
        $proposal = $this->proposal(ProposalStatus::Approved, [
            'penilaian' => [now()->subDays(10)->toDateString(), now()->subDay()->toDateString()],
            'pengumuman' => [now()->subDay()->toDateString(), now()->addDays(3)->toDateString()],
        ]);
        $proposal->forceFill(['approved_amount' => 15_000_000])->save();
        $inactiveMember = $this->member($proposal, MemberStatus::Accepted);
        $inactiveMember->forceFill(['is_active' => false])->save();

        $this->actingAs(User::factory()->withRole(Role::PIMPINAN)->create());
        Volt::test('decisions.show', ['call' => $proposal->call])->call('publish')->assertHasNoErrors();

        $notification = $proposal->leader->notifications()->sole();
        $this->assertSame('decision.published', $notification->type);
        $this->assertSame('Selamat, proposal Anda didanai', $notification->data['title']);
        $this->assertStringContainsString('Rp 15.000.000', $notification->data['message']);
        $this->assertSame(0, $inactiveMember->notifications()->count());
    }

    public function test_opening_a_notification_marks_it_read_and_follows_its_link(): void
    {
        $proposal = $this->proposal(ProposalStatus::Submitted, []);
        $leader = $proposal->leader;
        Notifier::send($leader, new SimhitNotification('test', 'Judul uji', 'Pesan uji', Notifier::path('proposals.show', $proposal)));
        $notification = $leader->notifications()->sole();

        $this->actingAs($leader);
        $this->get(route('dashboard'))->assertOk()->assertSee('Judul uji');

        Volt::test('notifications.bell')
            ->assertSee('Judul uji')
            ->call('open', $notification->id)
            ->assertRedirect(route('proposals.show', $proposal));

        $this->assertNotNull($notification->fresh()->read_at);

        $this->actingAs(User::factory()->withRole(Role::DOSEN)->create());
        $this->expectException(ModelNotFoundException::class);
        Volt::test('notifications.bell')->call('open', $notification->id);
    }

    public function test_notification_page_marks_all_read_and_deletes_read_ones(): void
    {
        $user = User::factory()->withRole(Role::DOSEN)->create();
        foreach (['Pertama', 'Kedua'] as $title) {
            Notifier::send($user, new SimhitNotification('test', $title, 'Pesan', sendMail: false));
        }

        $this->actingAs($user);
        Volt::test('notifications.index')
            ->set('filter', 'belum-dibaca')
            ->assertSee('Pertama')
            ->call('markAllAsRead')
            ->assertDontSee('Pertama')
            ->assertDispatched('notifications-updated')
            ->call('deleteRead');

        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_deadline_reminders_are_sent_once_at_three_and_one_day_before(): void
    {
        $proposal = $this->proposal(ProposalStatus::Review, [
            'penilaian' => [now()->subDays(5)->toDateString(), now()->addDays(3)->toDateString()],
        ]);
        $reviewer = User::factory()->withRole(Role::REVIEWER)->create();
        $assignment = ReviewAssignment::factory()->for($proposal)->create([
            'reviewer_id' => $reviewer->id,
            'status' => ReviewAssignmentStatus::InProgress,
        ]);
        ReviewAssignment::factory()->for($proposal)->create(['status' => ReviewAssignmentStatus::Submitted]);

        $this->artisan('simhit:send-reminders')->assertSuccessful();
        $this->artisan('simhit:send-reminders')->assertSuccessful();

        $reminder = $reviewer->notifications()->sole();
        $this->assertSame('reminder', $reminder->type);
        $this->assertSame(route('reviews.show', $assignment, false), $reminder->data['path']);
        $this->assertSame(1, DatabaseNotification::count());

        $this->travel(1)->days();
        $this->artisan('simhit:send-reminders')->assertSuccessful();
        $this->assertSame(1, $reviewer->notifications()->count());

        $this->travel(1)->days();
        $this->artisan('simhit:send-reminders')->assertSuccessful();
        $this->assertSame(2, $reviewer->notifications()->count());
    }

    public function test_publishing_a_call_announces_it_to_lecturers_once(): void
    {
        $lecturer = User::factory()->withRole(Role::DOSEN)->create();
        $proposal = $this->proposal(ProposalStatus::Draft, [
            'pengajuan' => [now()->toDateString(), now()->addDays(20)->toDateString()],
        ]);
        $call = $proposal->call;
        $call->forceFill(['is_published' => false])->save();

        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());
        Volt::test('admin.calls.index')
            ->call('togglePublished', $call->id)
            ->call('togglePublished', $call->id)
            ->call('togglePublished', $call->id);

        $this->assertSame(1, $lecturer->notifications()->where('type', 'program.call_published')->count());
    }

    public function test_user_can_turn_off_email_notifications(): void
    {
        $user = User::factory()->withRole(Role::DOSEN)->create();

        $this->actingAs($user);
        Volt::test('profile.notification-preferences')
            ->assertSet('notifyByEmail', true)
            ->set('notifyByEmail', false);

        $this->assertFalse($user->fresh()->notify_by_email);
    }
}
