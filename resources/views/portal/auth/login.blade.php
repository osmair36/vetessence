@extends('portal.layouts.app', ['title' => 'Acessar Portal'])

@push('styles')
<style>
.auth-container{display:flex;align-items:center;justify-content:center;min-height:calc(100vh - 5rem);padding:2rem 1rem;background:{{ branding('sidebar_bg','#051c12') }}}
</style>
@endpush

@section('content')
@php($primary = branding('primary_color', '#455e36'))
<div class="auth-container">
    <div class="w-full max-w-md portal-card p-8 sm:p-10">
        <div class="text-center mb-8">
            <i class="fas fa-paw text-5xl mb-4" style="color: {{ $primary }}"></i>
            <h1 class="text-2xl font-bold text-gray-800">Portal do Tutor</h1>
            <p class="text-gray-500 mt-2">Acesse com seu WhatsApp cadastrado</p>
        </div>

        @if(session('otp_sent'))
            <div class="mb-4 rounded-lg bg-green-50 p-3 text-green-800">{{ session('otp_sent') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-4 rounded-lg bg-red-50 p-3 text-red-700">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('portal.login.code') }}" class="mb-6">
            @csrf
            <label class="portal-label" for="phone">WhatsApp cadastrado</label>
            <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" required autocomplete="tel" class="portal-input mb-4" placeholder="(44) 99999-9999">
            <button type="submit" class="portal-btn w-full text-white font-semibold" style="background: {{ $primary }}">
                <i class="fab fa-whatsapp"></i> Enviar código
            </button>
        </form>

        <div class="border-t pt-6">
            <p class="text-sm text-gray-500 mb-3">Já recebeu seu código?</p>
            <form method="POST" action="{{ route('portal.login.verify') }}">
                @csrf
                <label class="portal-label" for="verify-phone">WhatsApp cadastrado</label>
                <input id="verify-phone" type="tel" name="phone" required autocomplete="tel" class="portal-input mb-3" placeholder="(44) 99999-9999">
                <label class="portal-label" for="code">Código de 6 dígitos</label>
                <input id="code" type="text" name="code" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" class="portal-input mb-4" placeholder="000000">
                <button type="submit" class="portal-btn w-full text-white font-semibold" style="background: {{ $primary }}">Entrar no Portal</button>
            </form>
        </div>
    </div>
</div>
@endsection
