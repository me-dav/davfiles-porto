<?php

namespace Tests\Unit;

use App\Support\DailyBalance;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class DailyBalanceTest extends TestCase
{
    public function test_close_carries_over_as_next_day_open(): void
    {
        $days = DailyBalance::build(
            100_000,
            ['2026-12-01' => 30_000, '2026-12-03' => -200_000],
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-03')
        );

        $this->assertSame([
            ['date' => '2026-12-01', 'open' => 100_000, 'close' => 130_000],
            ['date' => '2026-12-02', 'open' => 130_000, 'close' => 130_000],
            ['date' => '2026-12-03', 'open' => 130_000, 'close' => -70_000],
        ], $days);
    }
}
