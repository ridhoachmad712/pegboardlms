<?php

namespace Tests\Unit;

use App\Support\HairlineIcons;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class HairlineIconsTest extends TestCase
{
    public function test_every_tabler_icon_in_views_maps_to_hairline_svg(): void
    {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
        $found = [];

        foreach ($it as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/\bti-([a-z0-9-]+)/', $content, $matches)) {
                foreach ($matches[1] as $bare) {
                    $found['ti-'.$bare] = true;
                }
            }
        }

        $this->assertNotEmpty($found);
        foreach (array_keys($found) as $tiClass) {
            $this->assertTrue(HairlineIcons::has($tiClass), "Missing Hairline mapping for {$tiClass}");
        }
    }

    public function test_active_icon_renders_outline_and_solid_groups_with_unique_masks(): void
    {
        $first = HairlineIcons::render('home', active: true);
        $second = HairlineIcons::render('home', active: false);

        $this->assertStringContainsString('class="hl-icon hl-sel"', $first);
        $this->assertStringContainsString('data-active=""', $first);
        $this->assertStringContainsString('<g class="hl-o">', $first);
        $this->assertStringContainsString('<g class="hl-s">', $first);

        $this->assertStringContainsString('class="hl-icon hl-sel"', $second);
        $this->assertStringNotContainsString('data-active', $second);

        preg_match('/id="(hlm[^"]+)"/', $first, $m1);
        preg_match('/id="(hlm[^"]+)"/', $second, $m2);
        $this->assertNotEmpty($m1[1] ?? '');
        $this->assertNotEmpty($m2[1] ?? '');
        $this->assertNotSame($m1[1], $m2[1]);
    }

    public function test_from_tabler_renders_hairline_svg_with_extra_classes(): void
    {
        $svg = HairlineIcons::fromTabler('ti-plus', 'me-1', 'aria-label="Tambah"');

        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('class="hl-icon me-1"', $svg);
        $this->assertStringContainsString('stroke-width="1.75"', $svg);
        $this->assertStringContainsString('aria-label="Tambah"', $svg);
        $this->assertStringNotContainsString('aria-hidden="true"', $svg);
    }
}
