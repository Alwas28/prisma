<?php

namespace Tests\Feature;

use App\Enums\GrantStage;
use App\Models\GrantCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GrantCallScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function scheduledCall(bool $published = true): GrantCall
    {
        $factory = GrantCall::factory()->withSchedule([
            'pengajuan' => ['2027-01-04', '2027-02-12'],
            'penilaian' => ['2027-02-22', '2027-03-12'],
            'pengumuman' => ['2027-03-19', '2027-03-19'],
        ]);

        return ($published ? $factory : $factory->draft())->create()->load('stages');
    }

    public function test_stage_is_open_only_within_its_inclusive_date_range(): void
    {
        $call = $this->scheduledCall();

        $this->assertFalse($call->isStageOpen(GrantStage::Submission, Carbon::parse('2027-01-03')));
        $this->assertTrue($call->isStageOpen(GrantStage::Submission, Carbon::parse('2027-01-04')));
        $this->assertTrue($call->isStageOpen(GrantStage::Submission, Carbon::parse('2027-02-12 23:59')));
        $this->assertFalse($call->isStageOpen(GrantStage::Submission, Carbon::parse('2027-02-13')));
        $this->assertTrue($call->isStageOpen(GrantStage::Announcement, Carbon::parse('2027-03-19')));
        $this->assertFalse($call->isStageOpen(GrantStage::Contract, Carbon::parse('2027-03-19')));
    }

    public function test_unpublished_call_has_no_open_stage(): void
    {
        $call = $this->scheduledCall(published: false);

        $this->assertFalse($call->isStageOpen(GrantStage::Submission, Carbon::parse('2027-01-10')));
        $this->assertSame('draft', $call->phase(Carbon::parse('2027-01-10')));
    }

    public function test_phase_follows_the_overall_schedule(): void
    {
        $call = $this->scheduledCall();

        $this->assertSame('upcoming', $call->phase(Carbon::parse('2027-01-03')));
        $this->assertSame('ongoing', $call->phase(Carbon::parse('2027-02-15')));
        $this->assertSame('finished', $call->phase(Carbon::parse('2027-03-20')));
    }

    public function test_in_stage_scope_finds_published_calls_with_an_ongoing_stage(): void
    {
        $open = $this->scheduledCall();
        $this->scheduledCall(published: false);

        $this->travelTo(Carbon::parse('2027-01-10'));

        $this->assertEquals([$open->id], GrantCall::inStage(GrantStage::Submission)->pluck('id')->all());
        $this->assertSame(0, GrantCall::inStage(GrantStage::Review)->count());
    }
}
