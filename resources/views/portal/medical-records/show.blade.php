@extends('portal.layouts.app', ['title' => 'Prontuário — ' . $pet->name])

@section('content')
@php($primary = branding('primary_color', '#455e36'))

<div class="mb-4 flex items-center justify-between flex-wrap gap-2">
    <a href="{{ route('portal.pets.health', $pet->id) }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Histórico de Saúde de {{ $pet->name }}
    </a>
</div>

<h1 class="text-2xl sm:text-3xl font-bold text-gray-800 flex items-center gap-2.5 mb-6">
    <i class="fas fa-notes-medical" style="color: {{ $primary }}" aria-hidden="true"></i>
    <span>Prontuário — {{ $pet->name }}</span>
</h1>

@forelse($pet->medicalRecords as $r)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 mb-4">
        <div class="flex justify-between items-start gap-2 pb-3 border-b border-gray-100">
            <span class="text-base font-bold text-gray-800">{{ ($r->date ?? $r->created_at)?->format('d/m/Y') }}</span>
            <span class="text-xs text-[#5C6760]">
                {{ $r->vet->name ?? 'Veterinário' }}@if($r->vet?->formatted_crmv) ({{ $r->vet->formatted_crmv }})@endif
            </span>
        </div>

        <div class="space-y-3 mt-3 text-sm">
            @if($r->chief_complaint)
                <div>
                    <span class="text-xs uppercase text-[#5C6760] block">Motivo da consulta</span>
                    <p class="text-gray-700">{{ strip_tags((string) $r->chief_complaint) }}</p>
                </div>
            @endif
            @if($r->diagnosis)
                <div>
                    <span class="text-xs uppercase text-[#5C6760] block">Diagnóstico</span>
                    <p class="text-gray-800 font-medium">{{ strip_tags((string) $r->diagnosis) }}</p>
                </div>
            @endif
            @if($r->treatment)
                <div>
                    <span class="text-xs uppercase text-[#5C6760] block">Conduta e recomendações</span>
                    <p class="text-gray-700">{{ strip_tags((string) $r->treatment) }}</p>
                </div>
            @endif
            @if($r->portal_summary)
                <div class="p-3 rounded-xl bg-green-50 text-green-900">
                    <strong class="block text-xs uppercase text-green-700 mb-1">Recomendações ao Tutor</strong>
                    {{ $r->portal_summary }}
                </div>
            @endif
        </div>
    </div>
@empty
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-notes-medical text-4xl text-gray-300 mb-3" aria-hidden="true"></i>
        <p class="text-gray-600 font-medium">Nenhum prontuário publicado encontrado para {{ $pet->name }}.</p>
    </div>
@endforelse
@endsection
