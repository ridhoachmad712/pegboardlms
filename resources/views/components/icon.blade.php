@props([
    'name',
    'active' => null,
    'size' => null,
    'solid' => false,
])
@php
    $class = trim((string) $attributes->get('class', ''));
    $extra = trim((string) $attributes->except('class'));
    $activeBool = is_null($active) ? null : (bool) $active;
@endphp
{!! \App\Support\HairlineIcons::render($name, $activeBool, $size ? (int) $size : null, $class, (bool) $solid, $extra) !!}
