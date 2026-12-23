<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\EnableBanking\SyncBudget;
use App\Services\EnableBanking\SyncSchedule;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SyncBudgetDescribeTimeTest extends TestCase
{
    public function test_a_later_day_is_written_in_the_users_date_format(): void
    {
        $now = CarbonImmutable::parse('2026-12-20 10:00', SyncSchedule::timezone());
        $time = CarbonImmutable::parse('2026-12-23 07:00', SyncSchedule::timezone());

        $this->assertSame('on 12/23/2026 at 07:00', SyncBudget::describeTime($time, null, $now));
        $this->assertSame('on 23.12.2026 at 07:00', SyncBudget::describeTime($time, new User(['preferred_date_format' => 'DD.MM.YYYY']), $now));
        $this->assertSame('tomorrow at 07:00', SyncBudget::describeTime($now->addDay()->setTime(7, 0), null, $now));
    }
}
