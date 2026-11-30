<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\Faculty;
use App\Models\GrantCall;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\Audit;
use App\Support\GrantReports;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class FacultyTest extends TestCase
{
    use RefreshDatabase;

    private function proposalFrom(StudyProgram $program, GrantCall $call, GrantScheme $scheme, string $title): Proposal
    {
        $leader = User::factory()->withRole(Role::DOSEN)->create(['study_program_id' => $program->id]);

        return Proposal::factory()->complete()->create([
            'grant_call_id' => $call->id,
            'grant_scheme_id' => $scheme->id,
            'leader_id' => $leader->id,
            'title' => $title,
            'status' => ProposalStatus::Approved,
            'approved_amount' => 10_000_000,
            'code' => 'PDP-2027-'.fake()->unique()->numerify('####'),
        ]);
    }

    public function test_admin_manages_faculties_and_programs(): void
    {
        $this->actingAs(User::factory()->withRole(Role::ADMIN_LPPM)->create());

        Volt::test('admin.units.index')
            ->call('createFaculty')
            ->set('facultyCode', 'ft')
            ->set('facultyName', 'Fakultas Teknik')
            ->call('saveFaculty')
            ->assertHasNoErrors();

        $faculty = Faculty::sole();
        $this->assertSame('FT', $faculty->code);

        Volt::test('admin.units.index')
            ->call('createProgram', $faculty->id)
            ->set('programCode', 'ti')
            ->set('programName', 'Teknik Informatika')
            ->call('saveProgram')
            ->assertHasNoErrors()
            ->call('createProgram', $faculty->id)
            ->set('programCode', 'ti2')
            ->set('programName', 'Teknik Informatika')
            ->call('saveProgram')
            ->assertHasErrors('programName');

        $program = StudyProgram::sole();
        User::factory()->create(['study_program_id' => $program->id]);

        Volt::test('admin.units.index')->call('deleteProgram', $program->id)->call('deleteFaculty', $faculty->id);
        $this->assertDatabaseHas('study_programs', ['id' => $program->id]);
        $this->assertDatabaseHas('faculties', ['id' => $faculty->id]);
    }

    public function test_faculty_follows_the_study_program(): void
    {
        $program = StudyProgram::factory()->create();
        $other = StudyProgram::factory()->create();
        $user = User::factory()->create(['study_program_id' => $program->id]);

        $this->assertSame($program->faculty_id, $user->faculty_id);

        $user->update(['study_program_id' => $other->id]);
        $this->assertSame($other->faculty_id, $user->fresh()->faculty_id);
    }

    public function test_registration_requires_a_study_program_once_programs_exist(): void
    {
        $this->seed(RoleSeeder::class);
        $program = StudyProgram::factory()->create();

        Volt::test('pages.auth.register')
            ->set('name', 'Dosen Baru')
            ->set('nidn', '0912345678')
            ->set('email', 'baru@umkendari.ac.id')
            ->set('password', 'password-kuat-123')
            ->set('password_confirmation', 'password-kuat-123')
            ->set('agreement', true)
            ->call('register')
            ->assertHasErrors('study_program_id')
            ->set('study_program_id', (string) $program->id)
            ->call('register')
            ->assertHasNoErrors();

        $this->assertSame($program->faculty_id, User::where('email', 'baru@umkendari.ac.id')->value('faculty_id'));
    }

    public function test_reports_filter_by_faculty_and_faculty_auditor_is_scoped(): void
    {
        $scheme = GrantScheme::factory()->create(['code' => 'PDP']);
        $call = GrantCall::factory()->hasAttached($scheme, ['budget_limit' => 20_000_000], 'schemes')->create();
        $engineering = StudyProgram::factory()->create();
        $health = StudyProgram::factory()->create();
        $own = $this->proposalFrom($engineering, $call, $scheme, 'Judul Teknik');
        $other = $this->proposalFrom($health, $call, $scheme, 'Judul Kesehatan');

        $summary = (new GrantReports(facultyId: $engineering->faculty_id))->summary();
        $this->assertSame(1, $summary['funnel']['Diajukan']);
        $this->assertSame([$engineering->faculty->name], array_keys($summary['faculties']->all()));

        $facultyAuditor = User::factory()->withRole(Role::AUDITOR)->create(['faculty_id' => $engineering->faculty_id]);
        $this->actingAs($facultyAuditor);

        Volt::test('reports.index')
            ->assertSet('faculty', (string) $engineering->faculty_id)
            ->set('faculty', (string) $health->faculty_id)
            ->assertSet('faculty', (string) $engineering->faculty_id);

        $this->get(route('proposals.show', $own))->assertOk();
        $this->get(route('proposals.show', $other))->assertForbidden();
        $this->get(route('reports.minutes', $call))->assertForbidden();

        Audit::log('decision.approved', $own, 'Keputusan judul teknik');
        Audit::log('decision.approved', $other, 'Keputusan judul kesehatan');
        Volt::test('audit.index')->assertSee('Keputusan judul teknik')->assertDontSee('Keputusan judul kesehatan');

        $universityAuditor = User::factory()->withRole(Role::AUDITOR)->create();
        $this->actingAs($universityAuditor)->get(route('proposals.show', $other))->assertOk();
        $this->get(route('reports.minutes', $call))->assertOk();
    }
}
