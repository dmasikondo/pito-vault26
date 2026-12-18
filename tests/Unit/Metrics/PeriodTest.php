<?php

namespace Tests\Unit\Metrics;

use App\Support\Metrics\Period;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class PeriodTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 18 November 2026.
        $this->travelTo(CarbonImmutable::parse('2026-11-18 10:00:00'));
    }

    public function test_presets_cover_the_expected_ranges(): void
    {
        $expected = [
            'this_week' => ['2026-11-16', '2026-11-22'],
            'last_week' => ['2026-11-09', '2026-11-15'],
            'this_month' => ['2026-11-01', '2026-11-30'],
            'last_month' => ['2026-10-01', '2026-10-31'],
            'this_quarter' => ['2026-10-01', '2026-12-31'],
            'last_quarter' => ['2026-07-01', '2026-09-30'],
            'last_90_days' => ['2026-08-21', '2026-11-18'],
            'this_year' => ['2026-01-01', '2026-12-31'],
            'last_year' => ['2025-01-01', '2025-12-31'],
        ];

        foreach ($expected as $preset => [$from, $to]) {
            $period = Period::preset($preset);

            $this->assertSame([$from, $to], [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')], $preset);
            $this->assertSame('00:00:00', $period->from->format('H:i:s'), $preset);
            $this->assertSame('23:59:59', $period->to->format('H:i:s'), $preset);
        }
    }

    public function test_the_previous_period_is_the_calendar_period_or_same_length_before(): void
    {
        $this->assertSame(['2026-10-01', '2026-10-31'], $this->range(Period::preset('this_month')->previous()));
        $this->assertSame(['2026-11-09', '2026-11-15'], $this->range(Period::preset('this_week')->previous()));
        $this->assertSame(['2025-01-01', '2025-12-31'], $this->range(Period::preset('this_year')->previous()));
        $this->assertSame(['2026-10-22', '2026-10-31'], $this->range(Period::fromInput('custom', '2026-11-01', '2026-11-10')->previous()));
    }

    public function test_bad_input_falls_back_and_custom_ranges_are_tidied(): void
    {
        $this->assertSame('this_month', Period::fromInput('next_century')->preset);
        $this->assertSame('this_month', Period::fromInput('custom', 'yesterday', '2026-11-10')->preset);

        $swapped = Period::fromInput('custom', '2026-11-10', '2026-11-01');
        $this->assertSame(['2026-11-01', '2026-11-10'], $this->range($swapped));
        $this->assertSame(['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-10'], $swapped->queryParams());

        $tooLong = Period::fromInput('custom', '1990-01-01', '2026-11-10');
        $this->assertSame('2021-11-11', $tooLong->from->format('Y-m-d'));
    }

    public function test_granularity_and_buckets_follow_the_length_of_the_period(): void
    {
        $month = Period::preset('this_month');
        $this->assertSame('day', $month->granularity());
        $this->assertCount(30, $month->buckets());
        $this->assertSame('2026-11-18', $month->bucketFor(CarbonImmutable::parse('2026-11-18 21:30')));

        $quarter = Period::preset('last_90_days');
        $this->assertSame('week', $quarter->granularity());
        $this->assertSame('2026-11-16', $quarter->bucketFor(CarbonImmutable::parse('2026-11-18')));
        $this->assertArrayHasKey('2026-11-16', $quarter->buckets());

        $year = Period::preset('this_year');
        $this->assertSame('month', $year->granularity());
        $this->assertSame(array_map(fn (int $month): string => sprintf('2026-%02d-01', $month), range(1, 12)), array_keys($year->buckets()));
        $this->assertSame('Nov', $year->buckets()['2026-11-01']);
    }

    public function test_labels_read_naturally(): void
    {
        $this->assertSame('1 – 30 Nov 2026', Period::preset('this_month')->label());
        $this->assertSame('28 Oct – 3 Nov 2026', Period::fromInput('custom', '2026-10-28', '2026-11-03')->label());
        $this->assertSame('30 Dec 2025 – 2 Jan 2026', Period::fromInput('custom', '2025-12-30', '2026-01-02')->label());
        $this->assertSame('5 Nov 2026', Period::fromInput('custom', '2026-11-05', '2026-11-05')->label());
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Period $period): array
    {
        return [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')];
    }

    public function test_a_quarter_is_compared_with_the_quarter_before(): void
    {
        $previous = Period::preset('this_quarter')->previous();
        $this->assertSame(['2026-07-01', '2026-09-30'], [$previous->from->format('Y-m-d'), $previous->to->format('Y-m-d')]);

        $beforeLast = Period::preset('last_quarter')->previous();
        $this->assertSame(['2026-04-01', '2026-06-30'], [$beforeLast->from->format('Y-m-d'), $beforeLast->to->format('Y-m-d')]);
    }

    public function test_the_trend_can_be_grouped_only_in_ways_that_suit_the_range(): void
    {
        $month = Period::preset('this_month');
        $this->assertSame(['day', 'week'], $month->groupings());
        $this->assertSame('week', $month->groupedBy('week')->granularity());
        $this->assertSame(['period' => 'this_month', 'group' => 'week'], $month->groupedBy('week')->queryParams());

        // Monthly does not suit one month, and the automatic grouping needs no parameter.
        $this->assertSame('day', $month->groupedBy('month')->granularity());
        $this->assertSame(['period' => 'this_month'], $month->groupedBy('day')->queryParams());
        $this->assertSame('day', $month->groupedBy('nonsense')->granularity());

        $year = Period::preset('this_year');
        $this->assertSame(['week', 'month'], $year->groupings());
        $this->assertCount(53, $year->groupedBy('week')->buckets());
    }
}
