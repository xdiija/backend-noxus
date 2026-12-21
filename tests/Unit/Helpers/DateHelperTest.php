<?php

namespace Tests\Unit\Helpers;

use App\Helpers\DateHelper;
use PHPUnit\Framework\TestCase;

class DateHelperTest extends TestCase
{
    public function test_formats_date_in_brazilian_format(): void
    {
        $this->assertSame('25/12/2026', DateHelper::toBR('2026-12-25'));
    }

    public function test_formats_timestamp_with_time_when_requested(): void
    {
        $this->assertSame('25/12/2026 14:30:05', DateHelper::toBR('2026-12-25 14:30:05', true));
    }

    public function test_drops_time_by_default(): void
    {
        $this->assertSame('25/12/2026', DateHelper::toBR('2026-12-25 14:30:05'));
    }

    public function test_returns_null_for_empty_values(): void
    {
        $this->assertNull(DateHelper::toBR(null));
        $this->assertNull(DateHelper::toBR(''));
    }
}
