<?php

namespace App\Http\Controllers\Staff;

use App\Enums\MetricDimensionEnum;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Support\Metrics\CaseMetrics;
use App\Support\Metrics\MetricDirection;
use App\Support\Metrics\MetricsScope;
use App\Support\Metrics\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads of the metrics page's numbers, scoped exactly like the page
 * (MetricsScope). Never includes report subjects, descriptions or tokens.
 */
class MetricsExportController extends Controller
{
    public const SECTIONS = ['overview', 'reports', 'teams', 'members', 'staff'];

    public function __invoke(Request $request, string $section): StreamedResponse
    {
        Gate::authorize('viewAny', Report::class);

        $period = Period::fromInput((string) $request->query('period', Period::DEFAULT_PRESET), $request->query('from'), $request->query('to'))
            ->groupedBy($request->query('group'));
        $scope = new MetricsScope($request->user(), $period);

        $allowed = match ($section) {
            'teams', 'staff' => $scope->level === MetricsScope::ORGANISATION,
            'members' => $scope->level === MetricsScope::TEAM,
            default => true,
        };

        abort_unless($allowed, 403);

        $rows = [...$this->aboutRows($scope), ...match ($section) {
            'overview' => $this->overviewRows($scope->caseMetrics()),
            'reports' => $this->reportRows($scope->caseMetrics()),
            'teams', 'members' => $this->groupRows($section === 'teams' ? $scope->teamRows() : $scope->memberRows()),
            'staff' => $this->staffRows($scope),
        }];

        $filename = Str::slug(config('app.name')."-metrics-{$section}-{$period->from->format('Y-m-d')}-to-{$period->to->format('Y-m-d')}").'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');

            foreach ($rows as $row) {
                fputcsv($output, array_map($this->safeCell(...), $row));
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * What the file covers, so a saved copy explains itself.
     *
     * @return array<int, array<int, string>>
     */
    private function aboutRows(MetricsScope $scope): array
    {
        return [
            [__('Scope'), $scope->title()],
            [__('Period'), $scope->period->label(), $scope->period->from->format('Y-m-d'), $scope->period->to->format('Y-m-d')],
            [__('Compared with'), $scope->period->previous()->label(), $scope->period->previous()->from->format('Y-m-d'), $scope->period->previous()->to->format('Y-m-d')],
            [__('Exported'), now()->format('Y-m-d H:i T')],
            [],
        ];
    }

    /**
     * Text a spreadsheet would run as a formula (starting with =, +, -, @, tab
     * or carriage return) is prefixed with an apostrophe. Numbers are left as
     * they are, so negative changes stay numbers.
     */
    private function safeCell(string|int|float|null $value): string|int|float|null
    {
        if (is_string($value) && $value !== '' && str_contains("=+-@\t\r", $value[0])) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @return array<int, array<int, string|int|float|null>>
     */
    private function overviewRows(CaseMetrics $metrics): array
    {
        $labels = [
            'received' => __('New reports'),
            'finished' => __('Resolved or closed'),
            'resolution_rate' => __('Resolution rate (%)'),
            'days_to_resolve' => __('Median days to resolve'),
            'days_to_pick_up' => __('Median days to pick up'),
        ];

        $rows = [[__('Measure'), $metrics->period->label(), $metrics->period->previous()->label(), __('Change'), __('Change unit'), __('Outcome')]];

        foreach ($labels as $metric => $label) {
            $comparison = $metrics->compare($metric);
            $rows[] = [
                $label,
                $comparison['current'],
                $comparison['previous'],
                $comparison['change'],
                match ($metric) {
                    'resolution_rate' => __('percentage points'),
                    'days_to_resolve', 'days_to_pick_up' => __('days'),
                    default => __('count'),
                },
                MetricDirection::outcome($metric, $comparison['current'], $comparison['previous']),
            ];
        }

        $snapshot = $metrics->snapshot();
        $rows[] = [];
        $rows[] = [__('Right now'), __('Count')];
        $rows[] = [__('Open'), $snapshot['open']];
        $rows[] = [__('High priority'), $snapshot['high']];
        $rows[] = [__('No update in :days days', ['days' => (int) config('pitovault.stale_case_days')]), $snapshot['stale']];

        $trend = $metrics->trend();
        $rows[] = [];
        $rows[] = [match ($metrics->period->granularity()) {
            'day' => __('Day'),
            'week' => __('Week starting'),
            default => __('Month starting'),
        }, __('New reports'), __('Resolved or closed')];

        foreach (array_keys($trend['labels']) as $index => $bucket) {
            $rows[] = [$bucket, $trend['received'][$index], $trend['finished'][$index]];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int>>
     */
    private function reportRows(CaseMetrics $metrics): array
    {
        $rows = [[__('Breakdown'), __('Value'), __('New reports'), __('Share of new reports (%)')]];
        $total = $metrics->received();

        foreach (MetricDimensionEnum::cases() as $dimension) {
            foreach ($metrics->breakdown($dimension) as $row) {
                $rows[] = [$dimension->label(), $row['label'], $row['count'], $total > 0 ? (int) round($row['count'] / $total * 100) : null];
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array{label: string, sublabel: string, metrics: array<string, int|float|null>}>  $groups
     * @return array<int, array<int, string|int|float|null>>
     */
    private function groupRows(array $groups): array
    {
        $rows = [[__('Name'), __('Details'), __('New reports'), __('Resolved or closed'), __('Resolution rate (%)'), __('Median days to resolve'), __('Open now'), __('Stale now')]];

        foreach ($groups as $group) {
            $metrics = $group['metrics'];
            $rows[] = [$group['label'], $group['sublabel'], $metrics['received'], $metrics['finished'], $metrics['resolution_rate'], $metrics['days_to_resolve'], $metrics['open'], $metrics['stale']];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int>>
     */
    private function staffRows(MetricsScope $scope): array
    {
        $staff = $scope->staffMetrics();
        $totals = $staff->totals();
        $activity = $staff->activity();

        $rows = [
            [__('Measure'), __('Value')],
            [__('Active staff'), $totals['active']],
            [__('Deactivated'), $totals['inactive']],
            [__('Last signed in this period'), $activity['signed_in']],
            [__('Never signed in'), $activity['never_signed_in']],
            [__('New accounts this period'), $activity['new_accounts']],
            [__('Investigators without a supervisor'), $activity['without_supervisor']],
            [],
            [__('Role'), __('Active staff')],
        ];

        foreach ($staff->byRole() as $role) {
            $rows[] = [$role['label'], $role['count']];
        }

        $rows[] = [];
        $rows[] = [__('Department'), __('Active staff')];

        foreach ($staff->byDepartment() as $department) {
            $rows[] = [$department['label'], $department['count']];
        }

        return $rows;
    }
}
