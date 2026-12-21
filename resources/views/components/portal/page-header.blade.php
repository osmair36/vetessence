@props([
    'title',
    'subtitle' => null,
    'kicker' => null,
    'icon' => null,
    'backUrl' => null,
    'backLabel' => 'Voltar',
])

<div {{ $attributes->merge(['class' => 'mb-6 portal-fade-in']) }}>
    @if($backUrl)
        <a href="{{ $backUrl }}"
           class="inline-flex items-center gap-2 text-sm font-semibold text-[#486B58] hover:text-[#163026] mb-3 min-h-[44px] transition">
            <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
            <span>{{ $backLabel }}</span>
        </a>
    @endif

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
        <div class="min-w-0">
            @if($kicker)
                <p class="portal-kicker mb-1.5">
                    @if($icon)<i class="fas {{ $icon }}" aria-hidden="true"></i>@endif
                    <span>{{ $kicker }}</span>
                </p>
            @endif
            <h1 class="portal-page-title flex items-center gap-2.5">
                @if($icon && !$kicker)
                    <i class="fas {{ $icon }} text-[#486B58] text-2xl shrink-0" aria-hidden="true"></i>
                @endif
                <span>{{ $title }}</span>
            </h1>
            @if($subtitle)
                <p class="text-sm sm:text-base text-[#5C6760] mt-1.5 max-w-2xl leading-relaxed">{{ $subtitle }}</p>
            @endif
        </div>

        @if(isset($actions))
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                {{ $actions }}
            </div>
        @endif
    </div>
</div>
