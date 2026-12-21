@props([
    'icon' => 'fa-paw',
    'title' => 'Nenhum registro encontrado',
    'description' => null,
    'actionUrl' => null,
    'actionLabel' => null,
    'actionIcon' => null,
    'headingTag' => 'h2',
])

@php
    $resolvedTag = in_array($headingTag, ['h2', 'h3', 'h4'], true) ? $headingTag : 'h2';
@endphp

<div {{ $attributes->merge(['class' => 'portal-empty portal-fade-in']) }}>
    <div class="portal-empty-icon" aria-hidden="true">
        <i class="fas {{ $icon }}"></i>
    </div>
    <{{ $resolvedTag }} class="portal-display text-lg font-semibold text-[#163026] mb-1.5">{{ $title }}</{{ $resolvedTag }}>
    @if($description)
        <p class="text-sm sm:text-base text-[#5C6760] max-w-md mx-auto mb-4">{{ $description }}</p>
    @endif
    @if($actionUrl && $actionLabel)
        <a href="{{ $actionUrl }}" class="portal-btn portal-btn-primary text-sm">
            @if($actionIcon)<i class="fas {{ $actionIcon }}" aria-hidden="true"></i>@endif
            <span>{{ $actionLabel }}</span>
        </a>
    @endif
    {{ $slot }}
</div>
