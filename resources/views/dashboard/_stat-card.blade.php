@php($sub = $sub ?? null)
@if ($url)
    <a href="{{ $url }}" class="v3-kpi">
        <div class="v3-kpi__top">
            <span class="text-truncate">{{ $label }}</span>
            <i class="ti ti-arrow-right flex-shrink-0"></i>
        </div>
        <div class="v3-kpi__mid">
            <span class="v3-kpi__val">{{ $value }}</span>
            @if (! empty($delta))
                <span class="small fw-semibold text-{{ $color }}">{{ $delta }}</span>
            @endif
        </div>
        @if ($sub)
            <div class="v3-kpi__sub text-truncate">{{ $sub }}</div>
        @endif
    </a>
@else
    <div class="v3-kpi">
        <div class="v3-kpi__top">
            <span class="text-truncate">{{ $label }}</span>
            <x-icon :name="$icon" class="text-{{ $color }} flex-shrink-0" style="opacity:1;" />
        </div>
        <div class="v3-kpi__mid">
            <span class="v3-kpi__val">{{ $value }}</span>
        </div>
        @if ($sub)
            <div class="v3-kpi__sub text-truncate">{{ $sub }}</div>
        @endif
    </div>
@endif
