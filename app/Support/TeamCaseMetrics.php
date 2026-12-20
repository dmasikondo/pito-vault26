<?php

namespace App\Support;

use App\Enums\CaseScopeEnum;
use App\Models\Report;
use App\Models\User;
use App\Support\Metrics\MetricDirection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Case numbers for each supervisor's team, and how each team compares with
 * the average team.
 *
 * A team's cases are those assigned to the supervisor or to an investigator
 * currently in their team, so moving an investigator moves their caseload too.
 */
class TeamCaseMetrics
{
    /**
     * The team a case belongs to: an investigator's supervisor, or the
     * supervisor themselves for their own cases. Needs reports joined to
     * their assignee as "assignees".
     */
    public const TEAM_OF = 'COALESCE(assignees.supervisor_id, assignees.id)';

    /**
     * Metrics per team, keyed by supervisor id.
     *
     * @var array<int, array{total: int, open: int, high: int, stale: int, finished: int, finish_rate: ?int, open_per_investigator: ?float}>
     */
    private array $teams = [];

    /**
     * @param  Collection<int, User>  $supervisors  with team_count loaded (active investigators)
     */
    public function __construct(Collection $supervisors)
    {
        $supervisorIds = $supervisors->pluck('id')->all();

        $counts = [
            'total' => $this->countPerTeam(CaseScopeEnum::ALL, $supervisorIds),
            'open' => $this->countPerTeam(CaseScopeEnum::OPEN, $supervisorIds),
            'high' => $this->countPerTeam(CaseScopeEnum::HIGH_PRIORITY, $supervisorIds),
            'stale' => $this->countPerTeam(CaseScopeEnum::STALE, $supervisorIds),
            'finished' => $this->countPerTeam(CaseScopeEnum::FINISHED, $supervisorIds),
        ];

        foreach ($supervisors as $supervisor) {
            $metrics = array_map(fn (array $perTeam): int => $perTeam[$supervisor->id] ?? 0, $counts);

            $this->teams[$supervisor->id] = [
                ...$metrics,
                'finish_rate' => $metrics['total'] > 0 ? (int) round($metrics['finished'] / $metrics['total'] * 100) : null,
                'open_per_investigator' => $supervisor->team_count > 0 ? round($metrics['open'] / $supervisor->team_count, 1) : null,
            ];
        }
    }

    /**
     * @return array{total: int, open: int, high: int, stale: int, finished: int, finish_rate: ?int, open_per_investigator: ?float}
     */
    public function forTeam(User $supervisor): array
    {
        return $this->teams[$supervisor->id];
    }

    /**
     * The average team's value for a metric, ignoring teams where it does not
     * apply (no cases yet, or no investigators). Null when no team has a value.
     */
    public function average(string $metric): ?float
    {
        $values = array_filter(array_column($this->teams, $metric), fn ($value): bool => $value !== null);

        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }

    /**
     * Totals across every team.
     *
     * @return array{total: int, open: int, high: int, stale: int, finished: int, finish_rate: ?int}
     */
    public function overall(): array
    {
        $sums = [];

        foreach (['total', 'open', 'high', 'stale', 'finished'] as $metric) {
            $sums[$metric] = array_sum(array_column($this->teams, $metric));
        }

        return [
            ...$sums,
            'finish_rate' => $sums['total'] > 0 ? (int) round($sums['finished'] / $sums['total'] * 100) : null,
        ];
    }

    /**
     * How a team's value compares with the average team: 'better', 'worse',
     * or 'neutral' (same as average, a metric with no better direction, or
     * nothing to compare with).
     *
     * @return 'better'|'worse'|'neutral'
     */
    public function standing(string $metric, int|float|null $value): string
    {
        return MetricDirection::compare($metric, $value, $this->average($metric));
    }

    /**
     * Conditions worth an administrator's attention for one team. Only metrics
     * with a meaningful direction are flagged: any stale case, more open cases
     * per investigator than the average team, team size away from the fair
     * share, and a resolution rate above or below the average. Plain counts
     * (total, open, resolved) are never flagged on their own.
     *
     * @return list<array{key: string, tone: 'warning'|'attention'|'positive', icon: string, label: string, scope: ?CaseScopeEnum}>
     */
    public function signals(User $supervisor, TeamBalance $balance): array
    {
        $team = $this->forTeam($supervisor);
        $teamSize = (int) $supervisor->team_count;
        $signals = [];

        if ($balance->statusFor($teamSize) === TeamBalance::TOO_MANY) {
            $signals[] = ['key' => 'size', 'tone' => 'warning', 'icon' => 'user-plus', 'scope' => null,
                'label' => __(':count investigators, above the fair share of :fair', ['count' => $teamSize, 'fair' => $balance->fairShareLabel()])];
        } elseif ($balance->statusFor($teamSize) === TeamBalance::TOO_FEW) {
            $signals[] = ['key' => 'size', 'tone' => 'attention', 'icon' => 'user-minus', 'scope' => null,
                'label' => trans_choice('{0} No investigators yet, below the fair share of :fair|{1} :count investigator, below the fair share of :fair|[2,*] :count investigators, below the fair share of :fair', $teamSize, ['count' => $teamSize, 'fair' => $balance->fairShareLabel()])];
        }

        if ($team['stale'] > 0) {
            $signals[] = ['key' => 'stale', 'tone' => 'warning', 'icon' => 'clock', 'scope' => CaseScopeEnum::STALE,
                'label' => trans_choice(':count case with no update in :days days|:count cases with no update in :days days', $team['stale'], ['count' => $team['stale'], 'days' => (int) config('pitovault.stale_case_days')])];
        }

        if ($this->canCompare() && $this->standing('open_per_investigator', $team['open_per_investigator']) === MetricDirection::WORSE) {
            $signals[] = ['key' => 'caseload', 'tone' => 'warning', 'icon' => 'scale', 'scope' => CaseScopeEnum::OPEN,
                'label' => __(':value open cases per investigator, above the average of :average', [
                    'value' => self::format($team['open_per_investigator']),
                    'average' => self::format($this->average('open_per_investigator')),
                ])];
        }

        if ($this->canCompare()) {
            $standing = $this->standing('finish_rate', $team['finish_rate']);

            if ($standing !== MetricDirection::NEUTRAL) {
                $rates = ['rate' => $team['finish_rate'], 'average' => self::format($this->average('finish_rate'))];
                $isBetter = $standing === MetricDirection::BETTER;

                $signals[] = ['key' => 'finish_rate', 'tone' => $isBetter ? 'positive' : 'attention',
                    'icon' => $isBetter ? 'arrow-up' : 'arrow-down', 'scope' => CaseScopeEnum::FINISHED,
                    'label' => $isBetter
                        ? __('Resolution rate :rate%, above the average of :average%', $rates)
                        : __('Resolution rate :rate%, below the average of :average%', $rates)];
            }
        }

        return $signals;
    }

    /**
     * Whether there is more than one team, so comparisons mean something.
     */
    public function canCompare(): bool
    {
        return count($this->teams) > 1;
    }

    /**
     * A number for display: whole numbers without decimals, others to one place.
     */
    public static function format(int|float|null $value): string
    {
        return MetricDirection::format($value);
    }

    /**
     * Cases in one view, counted per team.
     *
     * @param  array<int, int>  $supervisorIds
     * @return array<int, int> keyed by supervisor id
     */
    private function countPerTeam(CaseScopeEnum $scope, array $supervisorIds): array
    {
        if ($supervisorIds === []) {
            return [];
        }

        $teamOf = self::TEAM_OF;

        return $scope->apply($this->teamCases($teamOf, $supervisorIds))
            ->selectRaw("{$teamOf} as team_id, COUNT(*) as aggregate")
            ->groupByRaw($teamOf)
            ->toBase()
            ->get()
            ->pluck('aggregate', 'team_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * @param  array<int, int>  $supervisorIds
     * @return Builder<Report>
     */
    private function teamCases(string $teamOf, array $supervisorIds): Builder
    {
        return Report::query()
            ->join('users as assignees', 'assignees.id', '=', 'reports.assigned_to')
            ->whereIn(DB::raw($teamOf), $supervisorIds);
    }
}
