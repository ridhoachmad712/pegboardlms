<?php

namespace App\Support;

/**
 * Hairline Icons SVG renderer & Tabler compatibility adapter.
 * Sumber ikon: Hairline Icons (https://github.com/Hairline-UI/hairline-icons — MIT License).
 */
class HairlineIcons
{
    private const FILLED_TABLER = [
        'ti-circle-check-filled',
        'ti-square-rounded-filled',
    ];

    /** @var array{map: array<string, string>, icons: array<string, array<string, string>>}|null */
    private static ?array $registry = null;

    private static int $maskCounter = 0;

    /** @return array{map: array<string, string>, icons: array<string, array<string, string>>} */
    private static function registry(): array
    {
        if (self::$registry === null) {
            $path = resource_path('icons/hairline.php');
            self::$registry = is_file($path) ? require $path : ['map' => [], 'icons' => []];
        }

        return self::$registry;
    }

    public static function resolveName(string $name): string
    {
        $clean = trim($name);
        if (str_starts_with($clean, 'ti ')) {
            $clean = trim(substr($clean, 3));
        }

        if ($clean === 'file-text') {
            return 'scroll-text';
        }

        $reg = self::registry();
        if (isset($reg['map'][$clean])) {
            return $reg['map'][$clean];
        }
        if (! str_starts_with($clean, 'ti-') && isset($reg['map']['ti-'.$clean])) {
            return $reg['map']['ti-'.$clean];
        }

        return $clean;
    }

    public static function has(string $name): bool
    {
        $resolved = self::resolveName($name);
        $reg = self::registry();

        return isset($reg['icons'][$resolved]);
    }

    /** @return array<string, string> */
    public static function tablerMap(): array
    {
        return self::registry()['map'];
    }

    public static function render(
        string $name,
        ?bool $active = null,
        ?int $size = null,
        string $class = '',
        bool $solid = false,
        string $extraAttrs = '',
    ): string {
        $reg = self::registry();
        $resolved = self::resolveName($name);
        $entry = $reg['icons'][$resolved] ?? null;

        if (! $entry) {
            $cls = trim('ti '.$name.' '.$class);

            return '<i class="'.e($cls).'"'.($extraAttrs !== '' ? ' '.$extraAttrs : '').'></i>';
        }

        $use16 = $size !== null && $size <= 17 && isset($entry['o16']);
        $outline = $use16 ? $entry['o16'] : $entry['o'];
        $solidInner = $use16 ? ($entry['s16'] ?? null) : ($entry['s'] ?? null);
        $hasSolid = $solidInner !== null && $solidInner !== $outline;

        $prefix = 'hlm'.(++self::$maskCounter).'_';
        $outline = self::scopeMaskIds($outline, $prefix.'o_');
        if ($hasSolid) {
            $solidInner = self::scopeMaskIds($solidInner, $prefix.'s_');
        }

        $viewBox = $use16 ? '0 0 16 16' : '0 0 20 20';
        $strokePx = $size ?? 20;
        $strokeWidth = $strokePx <= 17
            ? '1.5'
            : ($strokePx > 20 ? (string) round(1.75 * pow($strokePx / 20, -0.4), 3) : '1.75');

        $classes = ['hl-icon'];
        if ($active !== null && $hasSolid) {
            $classes[] = 'hl-sel';
        }
        if (trim($class) !== '') {
            $classes[] = trim($class);
        }

        $attrs = 'xmlns="http://www.w3.org/2000/svg" viewBox="'.$viewBox.'"'
            .' fill="none" stroke="currentColor" stroke-width="'.$strokeWidth.'"'
            .' stroke-linecap="round" stroke-linejoin="round"'
            .' class="'.e(implode(' ', $classes)).'"';

        if ($size !== null) {
            $attrs .= ' width="'.$size.'" height="'.$size.'"';
        }
        if ($active === true && $hasSolid) {
            $attrs .= ' data-active=""';
        }

        $extra = trim($extraAttrs);
        if ($extra !== '') {
            $attrs .= ' '.$extra;
        }
        if (! preg_match('/\baria-(hidden|label|labelledby)\s*=/i', $extra)) {
            $attrs .= ' aria-hidden="true"';
        }
        if (! preg_match('/\bfocusable\s*=/i', $extra)) {
            $attrs .= ' focusable="false"';
        }

        if ($active !== null && $hasSolid) {
            $body = '<g class="hl-o">'.$outline.'</g><g class="hl-s">'.$solidInner.'</g>';
        } elseif ($solid && $hasSolid) {
            $body = $solidInner;
        } else {
            $body = $outline;
        }

        return '<svg '.$attrs.'>'.$body.'</svg>';
    }

    public static function fromTabler(string $tiName, string $extraClass = '', string $extraAttrs = ''): string
    {
        $solid = in_array($tiName, self::FILLED_TABLER, true);

        return self::render($tiName, null, null, trim($extraClass), $solid, trim($extraAttrs));
    }

    private static function scopeMaskIds(string $svgInner, string $prefix): string
    {
        if (! str_contains($svgInner, 'id=')) {
            return $svgInner;
        }

        $svgInner = (string) preg_replace('/\bid="([^"]+)"/', 'id="'.$prefix.'$1"', $svgInner);

        return (string) preg_replace('/url\(#([^)]+)\)/', 'url(#'.$prefix.'$1)', $svgInner);
    }
}
