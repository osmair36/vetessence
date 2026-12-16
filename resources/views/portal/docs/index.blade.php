@extends('portal.layouts.app', ['title' => $currentPage === 'index' ? 'Manual do Tutor' : ($currentLabel ?? 'Manual do Tutor')])

@push('styles')
<style>
.docs-content h1 {
    font-family: var(--ab-font-display, 'Fraunces', Georgia, serif);
    font-size: 1.75rem;
    font-weight: 500;
    margin-bottom: 1rem;
    border-bottom: 1px solid var(--ab-sand-200, #E4DCCE);
    padding-bottom: 0.6rem;
    color: var(--ab-forest-900, #163026);
}
.docs-content h2 {
    font-family: var(--ab-font-display, 'Fraunces', Georgia, serif);
    font-size: 1.35rem;
    font-weight: 500;
    margin-top: 1.5rem;
    margin-bottom: 0.75rem;
    color: var(--ab-forest-900, #163026);
}
.docs-content h3 {
    font-size: 1.125rem;
    font-weight: 700;
    margin-top: 1.25rem;
    margin-bottom: 0.5rem;
    color: var(--ab-forest-700, #264E3F);
}
.docs-content p, .docs-content li {
    margin-bottom: 0.65rem;
    line-height: 1.7;
    color: var(--ab-ink-600, #414B45);
    font-size: 0.96875rem;
}
.docs-content ul, .docs-content ol { margin-bottom: 0.85rem; padding-left: 1.5rem; list-style: disc; }
.docs-content ol { list-style: decimal; }
.docs-content code { background: var(--ab-sand-100, #F2ECE1); padding: 0.12rem 0.45rem; border-radius: 6px; font-size: 0.9rem; color: var(--ab-terracotta-700, #8F4B2F); }
.docs-content pre { background: #163026; color: #FAF8F4; padding: 1.15rem; border-radius: 12px; overflow-x: auto; margin-bottom: 1rem; }
.docs-content pre code { background: transparent; color: inherit; padding: 0; }
.docs-content table { width: 100%; margin-bottom: 1rem; border-collapse: collapse; }
.docs-content th, .docs-content td { border: 1px solid var(--ab-sand-200, #E4DCCE); padding: 0.65rem 0.9rem; text-align: left; font-size: 0.9rem; }
.docs-content th { background: var(--ab-sand-100, #F2ECE1); font-weight: 700; color: var(--ab-forest-900, #163026); }
.docs-content hr { margin: 1.5rem 0; border-color: var(--ab-sand-200, #E4DCCE); }
.docs-content a { color: var(--ab-forest-700, #264E3F); text-decoration: underline; font-weight: 600; }
.docs-content a:hover { color: var(--ab-terracotta-600, #9D4F30); }
.docs-content blockquote {
    border-left: 4px solid var(--ab-sage-500, #486B58);
    padding: 0.85rem 1.15rem;
    margin: 1rem 0;
    color: var(--ab-ink-600, #414B45);
    background: var(--ab-sage-100, #E8EFEA);
    border-radius: 0 12px 12px 0;
}
.docs-content strong { font-weight: 700; color: var(--ab-forest-900, #163026); }
</style>
@endpush

@section('content')
<x-portal.page-header
    kicker="Ajuda & Orientações"
    title="Manual do Tutor"
    subtitle="Guia prático para utilizar todos os recursos do Portal do Tutor Amigo Bicho."
    icon="fa-book-open"
    :back-url="route('portal.dashboard')"
    back-label="Voltar ao Início"
/>

<div class="flex flex-col lg:flex-row gap-6">
    <aside class="lg:w-72 shrink-0" aria-label="Tópicos do manual">
        <div class="portal-card overflow-hidden lg:sticky lg:top-24">
            <div class="px-4 py-3.5 bg-[#F2ECE1] border-b border-[#E4DCCE]">
                <h2 class="font-bold text-[#163026] text-sm uppercase tracking-wider flex items-center gap-2">
                    <i class="fas fa-list text-[#486B58]" aria-hidden="true"></i>
                    Conteúdo
                </h2>
            </div>
            <div class="p-2.5 space-y-1">
                @foreach($sidebar as $item)
                    <a href="{{ route('portal.docs.show', $item['page']) }}"
                       @if($currentPage === $item['page']) aria-current="page" @endif
                       class="block px-3.5 py-2.5 rounded-xl text-sm transition {{ $currentPage === $item['page'] ? 'bg-[#E8EFEA] text-[#163026] font-bold' : 'text-[#5C6760] hover:bg-[#FAF8F4] hover:text-[#163026]' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
    </aside>

    <article class="flex-1 min-w-0">
        <div class="portal-card p-6 sm:p-9 docs-content">
            {!! $html !!}
        </div>
    </article>
</div>
@endsection
