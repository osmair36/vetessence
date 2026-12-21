@props([
    'tone' => 'neutral',
    'icon' => null,
])

@php
    $toneClass = match ($tone) {
        'success' => 'portal-badge--success',
        'warning' => 'portal-badge--warning',
        'danger' => 'portal-badge--danger',
        'info' => 'portal-badge--info',
        'terracotta' => 'portal-badge--terracotta',
        default => 'portal-badge--neutral',
    };
@endphp

<span {{ $attributes->merge(['class' => 'portal-badge ' . $toneClass]) }}>
    @if($icon)<i class="fas {{ $icon }} text-[11px]" aria-hidden="true"></i>@endif
    {{ $slot }}
</span>
