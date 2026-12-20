<?php

namespace App\Support\Metrics;

use App\Enums\MetricDimensionEnum;
use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\TeamBalance;
use App\Support\TeamCaseMetrics;

/**
 * Short factual statements about a metrics scope, worked out from the same
 * numbers the page shows. Only what the data supports: no forecasts, causes
 * or advice, and never anything about an individual report.
 */
class MetricsInsights
{
    public function __construct(private readonly MetricsScope $scope) {}

    /**
     * Most pressing first: what needs attention now, then how the period went.
     *
     * @return list<array{key: string, tone: 'warning'|'info', icon: string, text: string, href: ?string}>
     */
    public function all(): array
    {
        $metrics = $this->scope->caseMetrics();
        $snapshot = $metrics->snapshot();
        $staleDays = (int) config('pitovault.stale_case_days');
        $insights = [];

        if ($snapshot['stale'] > 0) {
            $insights[] = $this->insight('stale', 'warning', 'clock',
                trans_choice('{1} 1 open case has had no status change in the last :days days.|[2,*] :count open cases have had no status change in the last :days days.', $snapshot['stale'], ['count' => $snapshot['stale'], 'days' => $staleDays]),
                $this->scope->reportsUrl(['status' => 'stale'], withPeriod: false));
        }

        if ($snapshot['high'] > 0) {
            $insights[] = $this->insight('high', 'warning', 'exclamation-triangle',
                trans_choice('{1} 1 high-priority case is open.|[2,*] :count high-priority cases are open.', $snapshot['high'], ['count' => $snapshot['high']]),
                $this->scope->reportsUrl(['status' => 'open', 'priority' => 3], withPeriod: false));
        }

        if ($teamInsight = $this->busiestTeam()) {
            $insights[] = $teamInsight;
        }

        if ($balance = $this->intakeAgainstOutput($metrics)) {
            $insights[] = $balance;
        }

        if ($volume = $this->volumeChange($metrics)) {
            $insights[] = $volume;
        }

        if ($categories = $this->topCategories($metrics)) {
            $insights[] = $categories;
        }

        return $insights;
    }

    /**
     * Reports received against cases resolved or closed in the period. These
     * are two counts, not the same cases, and the text says so.
     *
     * @return array{key: string, tone: 'warning'|'info', icon: string, text: string, href: ?string}|null
     */
    private function intakeAgainstOutput(CaseMetrics $metrics): ?array
    {
        $received = $metrics->received();
        $finished = $metrics->finished();

        if ($received === 0 && $finished === 0) {
            return null;
        }

        $text = match (true) {
            $received > $finished => __(':received reports came in and :finished cases were resolved or closed: :difference more arrived than were finished.', ['received' => $received, 'finished' => $finished, 'difference' => $received - $finished]),
            $finished > $received => __(':received reports came in and :finished cases were resolved or closed: :difference more were finished than arrived.', ['received' => $received, 'finished' => $finished, 'difference' => $finished - $received]),
            default => __(':received reports came in and the same number of cases were resolved or closed.', ['received' => $received]),
        };

        return $this->insight('intake', $received > $finished ? 'warning' : 'info', 'scale', $text.' '.__('These are counts for the period, not the same cases.'), null);
    }

    /**
     * New reports against the previous period, when it had any.
     *
     * @return array{key: string, tone: 'warning'|'info', icon: string, text: string, href: ?string}|null
     */
    private function volumeChange(CaseMetrics $metrics): ?array
    {
        $comparison = $metrics->compare('received');
        $current = (int) $comparison['current'];
        $previous = (int) $comparison['previous'];
        $previousLabel = $metrics->period->previous()->label();

        if ($current === $previous) {
            return $current === 0 ? null : $this->insight('volume', 'info', 'minus', __('New reports were the same as in :previous (:count).', ['previous' => $previousLabel, 'count' => $current]), null);
        }

        if ($previous === 0) {
            return $this->insight('volume', 'info', 'arrow-trending-up', __(':count new reports, against none in :previous.', ['count' => $current, 'previous' => $previousLabel]), null);
        }

        $percent = (int) round(abs($current - $previous) / $previous * 100);

        return $this->insight('volume', 'info', $current > $previous ? 'arrow-trending-up' : 'arrow-trending-down', $current > $previous
            ? __('New reports rose from :previous to :current (+:percent%) compared with :period.', ['previous' => $previous, 'current' => $current, 'percent' => $percent, 'period' => $previousLabel])
            : __('New reports fell from :previous to :current (−:percent%) compared with :period.', ['previous' => $previous, 'current' => $current, 'percent' => $percent, 'period' => $previousLabel]), null);
    }

    /**
     * The most reported category, or the categories tied for most.
     *
     * @return array{key: string, tone: 'warning'|'info', icon: string, text: string, href: ?string}|null
     */
    private function topCategories(CaseMetrics $metrics): ?array
    {
        $rows = $metrics->breakdown(MetricDimensionEnum::CATEGORY);

        if ($rows === []) {
            return null;
        }

        $total = array_sum(array_column($rows, 'count'));
        $top = $rows[0]['count'];
        $leaders = array_values(array_filter($rows, fn (array $row): bool => $row['count'] === $top));

        if (count($leaders) > 3) {
            return null;
        }

        $names = array_column($leaders, 'label');
        $share = (int) round($top / $total * 100);

        $text = count($leaders) === 1
            ? __(':category was the most reported category: :count of :total new reports (:share%).', ['category' => $names[0], 'count' => $top, 'total' => $total, 'share' => $share])
            : __(':categories were the most reported categories, with :count new reports each.', ['categories' => implode(' '.__('and').' ', $names), 'count' => $top]);

        return $this->insight('category', 'info', 'tag', $text, count($leaders) === 1 && $leaders[0]['filter'] ? $this->scope->reportsUrl($leaders[0]['filter']) : null);
    }

    /**
     * For administrators: the team with the most open cases per investigator,
     * when that is above the average team (the Teams page's rule).
     *
     * @return array{key: string, tone: 'warning'|'info', icon: string, text: string, href: ?string}|null
     */
    private function busiestTeam(): ?array
    {
        if ($this->scope->level !== MetricsScope::ORGANISATION) {
            return null;
        }

        $supervisors = User::query()
            ->active()
            ->withRole(RoleEnum::SUPERVISOR)
            ->withCount(['team' => fn ($query) => $query->active()->withRole(RoleEnum::INVESTIGATOR)])
            ->get();

        if ($supervisors->count() < 2) {
            return null;
        }

        $teams = new TeamCaseMetrics($supervisors);
        $balance = new TeamBalance(User::active()->withRole(RoleEnum::INVESTIGATOR)->count(), $supervisors->count());

        $busiest = $supervisors
            ->filter(fn (User $supervisor): bool => collect($teams->signals($supervisor, $balance))->contains('key', 'caseload'))
            ->sortByDesc(fn (User $supervisor): float => (float) $teams->forTeam($supervisor)['open_per_investigator'])
            ->first();

        if ($busiest === null) {
            return null;
        }

        return $this->insight('team', 'warning', 'user-group', __(':name\'s team holds :value open cases per investigator, above the average team (:average).', [
            'name' => $busiest->full_name,
            'value' => MetricDirection::format($teams->forTeam($busiest)['open_per_investigator']),
            'average' => MetricDirection::format($teams->average('open_per_investigator')),
        ]), route('staff.teams.index'));
    }

    /**
     * @param  'warning'|'info'  $tone
     * @return array{key: string, tone: 'warning'|'info', icon: string, text: string, href: ?string}
     */
    private function insight(string $key, string $tone, string $icon, string $text, ?string $href): array
    {
        return ['key' => $key, 'tone' => $tone, 'icon' => $icon, 'text' => $text, 'href' => $href];
    }
}
