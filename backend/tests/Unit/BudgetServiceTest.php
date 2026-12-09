<?php

namespace Tests\Unit;

use App\Support\BudgetService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class BudgetServiceTest extends TestCase
{
    private function r(string $type, int $day, string $on): array
    {
        [$s, $e] = BudgetService::range($type, $day, Carbon::parse($on));

        return [$s->toDateString(), $e->toDateString()];
    }

    public function test_weekly_starts_on_monday(): void
    {
        $this->assertSame(['2026-11-02', '2026-11-08'], $this->r('weekly', 1, '2026-11-04'));
        $this->assertSame(['2026-11-02', '2026-11-08'], $this->r('weekly', 1, '2026-11-08'));
        $this->assertSame(['2026-11-09', '2026-11-15'], $this->r('weekly', 1, '2026-11-09'));
    }

    public function test_monthly_from_day_one(): void
    {
        $this->assertSame(['2026-11-01', '2026-11-30'], $this->r('monthly', 1, '2026-11-04'));
        $this->assertSame(['2026-02-01', '2026-02-28'], $this->r('monthly', 1, '2026-02-15'));
    }

    public function test_monthly_from_payday(): void
    {
        $this->assertSame(['2026-10-25', '2026-11-24'], $this->r('monthly', 25, '2026-11-04'));
        $this->assertSame(['2026-11-25', '2026-12-24'], $this->r('monthly', 25, '2026-11-25'));
        $this->assertSame(['2025-12-25', '2026-01-24'], $this->r('monthly', 25, '2026-01-10'));
    }

    public function test_color_bands(): void
    {
        $this->assertSame('#22c55e', BudgetService::color(0));
        $this->assertSame('#22c55e', BudgetService::color(30));
        $this->assertSame('#eab308', BudgetService::color(60));
        $this->assertSame('#f97316', BudgetService::color(80));
        $this->assertSame('#ef4444', BudgetService::color(120));
    }

    public function test_plan_summary_counts_paid_items_and_allocation(): void
    {
        // trip 1jt: hotel 200k dibayar 180k, transport 300k dibayar 330k, makan 200k belum
        $p = BudgetService::planSummary([
            ['planned' => 200_000, 'actual' => 180_000],
            ['planned' => 300_000, 'actual' => 330_000],
            ['planned' => 200_000, 'actual' => null],
        ], 1_000_000);

        $this->assertSame(3, $p['count']);
        $this->assertSame(2, $p['paid_count']);
        $this->assertSame(700_000, $p['planned']);
        $this->assertSame(510_000, $p['actual']);
        $this->assertSame(-10_000, $p['diff']);         // 500k direncanakan, 510k dibayar
        $this->assertSame(200_000, $p['pending']);
        $this->assertSame(300_000, $p['unallocated']);
    }

    public function test_plan_summary_flags_over_allocation(): void
    {
        $p = BudgetService::planSummary([
            ['planned' => 700_000, 'actual' => null],
            ['planned' => 400_000, 'actual' => null],
        ], 1_000_000);

        $this->assertSame(0, $p['paid_count']);
        $this->assertSame(0, $p['diff']);
        $this->assertSame(-100_000, $p['unallocated']);
    }

    public function test_labels(): void
    {
        $this->assertSame('Aman', BudgetService::label(20));
        $this->assertSame('Waspada', BudgetService::label(55));
        $this->assertSame('Hati-hati', BudgetService::label(75));
        $this->assertSame('Kritis', BudgetService::label(95));
        $this->assertSame('Lewat', BudgetService::label(101));
    }
}