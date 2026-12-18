<?php

namespace App\Support\Metrics;

use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\User;
use App\Support\TeamCaseMetrics;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which cases and people a staff member's metrics cover, shared by the
 * metrics page and its CSV export so both always show the same numbers:
 * administrators see the whole organisation, team supervisors their team,
 * investigators only their own cases.
 */
class MetricsScope
{
    public const ORGANISATION = 'organisation';

    public const TEAM = 'team';

    public const OWN = 'own';

    /** @var self::ORGANISATION|self::TEAM|self::OWN */
    public readonly string $level;

    private ?CaseMetrics $caseMetrics = null;

    public function __construct(
        public readonly User $user,
        public readonly Period $period,
    ) {
        $this->level = match (true) {
            $user->isAdmin() => self::ORGANISATION,
            $user->isTeamSupervisor() => self::TEAM,
            default => self::OWN,
        };
    }

    public function title(): string
    {
        return match ($this->level) {
            self::ORGANISATION => __('Whole organisation'),
            self::TEAM => __('Your team'),
            self::OWN => __('Your cases'),
        };
    }

    /**
     * The cases these metrics cover.
     *
     * @return Builder<Report>
     */
    public function cases(): Builder
    {
        return match ($this->level) {
            self::ORGANISATION => Report::query(),
            self::TEAM => Report::query()->visibleTo($this->user),
            self::OWN => Report::query()->where('reports.assigned_to', $this->user->id),
        };
    }

    public function caseMetrics(): CaseMetrics
    {
        return $this->caseMetrics ??= new CaseMetrics($this->cases(), $this->period);
    }

    /**
     * Each active supervisor's team over the period (administrators only).
     *
     * @return array<int, array{user: User, label: string, sublabel: string, href: ?string, metrics: array<string, int|float|null>}>
     */
    public function teamRows(): array
    {
        $supervisors = User::query()
            ->active()
            ->withRole(RoleEnum::SUPERVISOR)
            ->with('department')
            ->withCount(['team' => fn ($query) => $query->active()->withRole(RoleEnum::INVESTIGATOR)])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $perTeam = (new CaseMetrics(Report::query(), $this->period))->byGroup(TeamCaseMetrics::TEAM_OF);

        return $supervisors->map(fn (User $supervisor): array => $this->row(
            $supervisor,
            trans_choice(':count investigator|:count investigators', $supervisor->team_count, ['count' => $supervisor->team_count]),
            $perTeam[$supervisor->id] ?? null,
        ))->all();
    }

    /**
     * The supervisor and each investigator in their team over the period
     * (team supervisors only). Includes members with no cases yet.
     *
     * @return array<int, array{user: User, label: string, sublabel: string, href: ?string, metrics: array<string, int|float|null>}>
     */
    public function memberRows(): array
    {
        $perMember = $this->caseMetrics()->byGroup('reports.assigned_to');

        $members = User::query()
            ->with('department')
            ->where(fn ($query) => $query
                ->whereKey($this->user->id)
                ->orWhere(fn ($query) => $query->active()->withRole(RoleEnum::INVESTIGATOR)->where('supervisor_id', $this->user->id))
                ->orWhereIn('id', array_keys($perMember)))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return $members->map(fn (User $member): array => $this->row(
            $member,
            $member->is($this->user) ? __('You') : ($member->department?->name ?? __('Investigator')),
            $perMember[$member->id] ?? null,
        ))->all();
    }

    /**
     * For an investigator: their median days to resolve beside their team's
     * and the organisation's, without revealing any colleague's own figure.
     *
     * @return array{you: ?float, team: ?float, organisation: ?float}
     */
    public function resolveTimeComparison(): array
    {
        $supervisor = $this->user->supervisor;

        return [
            'you' => $this->caseMetrics()->medianDaysToResolve(),
            'team' => $supervisor?->is_active
                ? (new CaseMetrics(Report::query()->visibleTo($supervisor), $this->period))->medianDaysToResolve()
                : null,
            'organisation' => (new CaseMetrics(Report::query(), $this->period))->medianDaysToResolve(),
        ];
    }

    /**
     * Factual statements about these cases, for the Operational insights section.
     *
     * @return list<array{key: string, tone: 'warning'|'info', icon: string, text: string, href: ?string}>
     */
    public function insights(): array
    {
        return (new MetricsInsights($this))->all();
    }

    public function staffMetrics(): StaffMetrics
    {
        return new StaffMetrics($this->period);
    }

    /**
     * A link to the reports list with the given filters, limited to cases
     * received in this period unless $withPeriod is false (for "right now" counts).
     *
     * @param  array<string, string|int>  $filters
     */
    public function reportsUrl(array $filters = [], bool $withPeriod = true): string
    {
        return route('staff.reports.index', [...$filters, ...($withPeriod ? $this->period->rangeParams() : [])]);
    }

    /**
     * @param  array<string, int|float|null>|null  $metrics
     * @return array{user: User, label: string, sublabel: string, href: ?string, metrics: array<string, int|float|null>}
     */
    private function row(User $person, string $sublabel, ?array $metrics): array
    {
        return [
            'user' => $person,
            'label' => $person->full_name,
            'sublabel' => $sublabel,
            'href' => $this->user->can('view', $person) ? route('staff.users.show', $person) : null,
            'metrics' => $metrics ?? ['received' => 0, 'finished' => 0, 'resolution_rate' => null, 'days_to_resolve' => null, 'open' => 0, 'stale' => 0],
        ];
    }
}
