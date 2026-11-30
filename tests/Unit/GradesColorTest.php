<?php

namespace Tests\Unit;

use App\Support\Grades;
use PHPUnit\Framework\TestCase;

class GradesColorTest extends TestCase
{
    public function test_score_color_matches_0_55_red_56_75_yellow_and_76_100_green(): void
    {
        $this->assertSame('red', Grades::scoreColor(0));
        $this->assertSame('red', Grades::scoreColor(55));
        $this->assertSame('red', Grades::scoreColor(55.9));

        $this->assertSame('yellow', Grades::scoreColor(56));
        $this->assertSame('yellow', Grades::scoreColor(65));
        $this->assertSame('yellow', Grades::scoreColor(75));
        $this->assertSame('yellow', Grades::scoreColor(75.9));

        $this->assertSame('green', Grades::scoreColor(76));
        $this->assertSame('green', Grades::scoreColor(90));
        $this->assertSame('green', Grades::scoreColor(100));

        $this->assertSame('secondary', Grades::scoreColor(null));
        $this->assertSame('secondary', Grades::scoreColor(''));
    }

    public function test_score_color_scales_proportionally_for_non_100_max_score(): void
    {
        $this->assertSame('red', Grades::scoreColor(25, 50));   // 50%
        $this->assertSame('yellow', Grades::scoreColor(30, 50)); // 60%
        $this->assertSame('green', Grades::scoreColor(40, 50));  // 80%
    }
}
