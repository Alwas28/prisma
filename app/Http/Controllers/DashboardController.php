<?php

namespace App\Http\Controllers;

use App\Enums\GrantStage;
use App\Enums\MemberStatus;
use App\Enums\ProposalStatus;
use App\Models\Announcement;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\GrantScheme;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Research\ResearchRecap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Dashboard for dosen and other non-admin roles; admins are sent to theirs.
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        $user = $request->user();
        $ledProposals = $user->ledProposals()->with(['call', 'scheme'])->latest()->get();

        return view('dosen.dashboard', [
            'user' => $user,
            'ledProposals' => $ledProposals,
            'stats' => [
                'draft' => $ledProposals->where('status', ProposalStatus::Draft)->count(),
                'submitted' => $ledProposals->reject(fn (Proposal $proposal) => $proposal->status === ProposalStatus::Draft)->count(),
                'funded' => $ledProposals->filter(fn (Proposal $proposal) => $proposal->statusFor($user)->isFunded())->count(),
                'memberships' => $user->proposalMemberships()->where('status', MemberStatus::Accepted)->count(),
            ],
            'pendingInvitations' => $user->proposalMemberships()->where('status', MemberStatus::Pending)->count(),
            'missingResearchIds' => $user->hasRole(Role::DOSEN) && ! $user->hasCompleteResearchIdentifiers()
                ? ($user->researcherProfile?->missingIdentifiers() ?? ['ORCID', 'ID SINTA', 'Scopus Author ID', 'Google Scholar'])
                : [],
            'researchIdsRequired' => Setting::enabled('research_ids_required'),
            'researchTrend' => $user->hasRole(Role::PIMPINAN) && $user->can('view-reports') ? $this->researchTrend() : null,
            'openCalls' => GrantCall::inStage(GrantStage::Submission)->with('stages')->withCount('schemes')->get(),
            'announcements' => Announcement::visibleTo($user)->limit(3)->get(),
        ]);
    }

    /**
     * Tren publikasi seluruh dosen untuk ringkasan di dashboard pimpinan.
     *
     * @return array{years: list<int>, series: list<array{label: string, color: string, values: list<int>}>}
     */
    private function researchTrend(): array
    {
        $recap = new ResearchRecap;
        $publications = $recap->publicationTrend();

        return [
            'years' => $recap->trendYears(),
            'series' => [
                ['label' => 'Jurnal bereputasi (Q1–Q4)', 'color' => 'var(--series-1)', 'values' => $publications['reputable']],
                ['label' => 'Terakreditasi SINTA', 'color' => 'var(--series-2)', 'values' => $publications['sinta']],
                ['label' => 'Publikasi lainnya', 'color' => 'var(--series-3)', 'values' => $publications['other']],
            ],
        ];
    }

    public function admin(Request $request): View
    {
        $dosenCount = User::whereHas('roles', fn ($query) => $query->where('name', Role::DOSEN))->count();

        return view('admin.dashboard', [
            'stats' => [
                'users' => User::count(),
                'dosen' => $dosenCount,
                'inactive' => User::where('is_active', false)->count(),
                'new_this_month' => User::where('created_at', '>=', now()->startOfMonth())->count(),
                'periods' => GrantPeriod::count(),
                'schemes' => GrantScheme::where('is_active', true)->count(),
                'open_calls' => GrantCall::inStage(GrantStage::Submission)->count(),
            ],
            'latestUsers' => User::with('roles')->latest()->take(6)->get(),
            'roles' => Role::withCount('users')->get(),
            'announcements' => Announcement::visibleTo($request->user())->limit(3)->get(),
        ]);
    }
}
