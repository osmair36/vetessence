@extends('portal.layouts.app', ['title' => 'Preferências de Comunicação'])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
@endphp

<div class="mb-4">
    <a href="{{ route('portal.notifications.index') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar para Notificações
    </a>
</div>

<div class="max-w-2xl mx-auto bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8">
    <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2.5 mb-2">
        <i class="fas fa-sliders-h" style="color: {{ $primary }}" aria-hidden="true"></i>
        <span>Preferências de Comunicação</span>
    </h1>
    <p class="text-sm text-[#5C6760] mb-6">
        Escolha como deseja receber avisos e lembretes da clínica. Você pode alterar seu consentimento (LGPD) a qualquer momento.
    </p>

    <form method="POST" action="{{ route('portal.preferences.update') }}" class="space-y-6">
        @csrf
        @method('PUT')
        <input type="hidden" name="notify_whatsapp" value="1">

        <fieldset class="border-0 p-0 m-0">
            <legend class="text-sm font-bold uppercase tracking-wide text-[#5C6760] mb-3">Canais Externos</legend>
            <div class="space-y-3">
                <label class="flex items-start gap-3 p-4 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50 min-h-[44px]">
                    <input type="checkbox" name="whatsapp_opt_in" value="1" {{ $tutor->whatsapp_opt_in ? 'checked' : '' }} class="mt-1 w-5 h-5 rounded border-gray-400">
                    <div>
                        <span class="font-semibold text-sm text-gray-800 block"><i class="fab fa-whatsapp text-green-700 mr-1" aria-hidden="true"></i> Autorizo receber avisos automáticos pelo WhatsApp</span>
                        <span class="text-xs text-[#5C6760]">Lembretes de vacinas, agendamentos, exames liberados e andamento de pedidos no número cadastrado.</span>
                    </div>
                </label>

                <label class="flex items-start gap-3 p-4 rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50 min-h-[44px]">
                    <input type="checkbox" name="notify_email" value="1" {{ $tutor->notify_email ? 'checked' : '' }} class="mt-1 w-5 h-5 rounded border-gray-400">
                    <div>
                        <span class="font-semibold text-sm text-gray-800 block"><i class="fas fa-envelope text-blue-700 mr-1" aria-hidden="true"></i> Receber avisos por E-mail</span>
                        <span class="text-xs text-[#5C6760]">
                            {{ $tutor->email ? 'Enviado para: ' . $tutor->email : 'Nenhum e-mail cadastrado atualmente.' }}
                        </span>
                    </div>
                </label>
            </div>
        </fieldset>

        <fieldset class="pt-4 border-t border-gray-100 border-0 p-0 m-0">
            <legend class="text-sm font-bold uppercase tracking-wide text-[#5C6760] mb-3">Categorias de Avisos</legend>
            <div class="space-y-2.5 text-sm">
                <label class="flex items-center gap-3 cursor-pointer min-h-[44px]">
                    <input type="checkbox" name="portal_notify_appointments" value="1" {{ ($tutor->portal_notify_appointments ?? true) ? 'checked' : '' }} class="w-5 h-5 rounded border-gray-400">
                    <span>Consultas e agendamentos</span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer min-h-[44px]">
                    <input type="checkbox" name="portal_notify_vaccines" value="1" {{ ($tutor->portal_notify_vaccines ?? true) ? 'checked' : '' }} class="w-5 h-5 rounded border-gray-400">
                    <span>Vacinas, vermífugos e antiparasitários</span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer min-h-[44px]">
                    <input type="checkbox" name="portal_notify_exams" value="1" {{ ($tutor->portal_notify_exams ?? true) ? 'checked' : '' }} class="w-5 h-5 rounded border-gray-400">
                    <span>Exames e laudos liberados</span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer min-h-[44px]">
                    <input type="checkbox" name="portal_notify_orders" value="1" {{ ($tutor->portal_notify_orders ?? true) ? 'checked' : '' }} class="w-5 h-5 rounded border-gray-400">
                    <span>Pedidos na loja e pagamentos</span>
                </label>
                <label class="flex items-center gap-3 cursor-pointer min-h-[44px]">
                    <input type="checkbox" name="portal_notify_marketing" value="1" {{ ($tutor->portal_notify_marketing ?? false) ? 'checked' : '' }} class="w-5 h-5 rounded border-gray-400">
                    <span>Campanhas preventivas e novidades da clínica</span>
                </label>
            </div>
        </fieldset>

        <div class="pt-4 border-t border-gray-100 flex justify-end">
            <button type="submit" class="px-6 py-2.5 min-h-[44px] rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95 transition" style="background: {{ $primary }}">
                <i class="fas fa-save mr-1" aria-hidden="true"></i> Salvar Preferências
            </button>
        </div>
    </form>
</div>
@endsection
