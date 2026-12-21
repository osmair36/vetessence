@extends('layouts.online-store', ['title' => 'Identificação do Tutor'])

@section('content')
<div style="max-width: 460px; margin: 24px auto;">
    <div class="ab-card">
        <div style="text-align:center; margin-bottom: 16px;">
            <div style="width:56px;height:56px;border-radius:16px;background:#dcfce7;color:var(--ab-primary);display:inline-flex;align-items:center;justify-content:center;font-size:1.6rem;margin-bottom:8px;">
                <i class="fas fa-user-check" aria-hidden="true"></i>
            </div>
            <h1 style="margin:0; font-size:1.25rem;">Acesse seu catálogo personalizado</h1>
            <p class="ab-muted" style="margin:6px 0 0;">
                Confirme seu telefone cadastrado na clínica para visualizar seus pets, comprar produtos e agendar serviços com segurança.
            </p>
        </div>

        @if(!empty($expiredMessage))
            <div class="ab-alert ab-alert-warning" role="status">
                <i class="fas fa-clock" aria-hidden="true"></i> {{ $expiredMessage }}
            </div>
        @endif

        @if($errors->any())
            <div class="ab-alert ab-alert-danger" role="alert">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('online-store.identify.submit') }}">
            @csrf
            <div style="margin-bottom: 12px;">
                <label class="ab-label" for="phone">WhatsApp / Telefone cadastrado *</label>
                <input id="phone" name="phone" type="tel" class="ab-input" required
                       @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror
                       value="{{ old('phone') }}" placeholder="(44) 99999-9999" autocomplete="tel">
                @error('phone')<p id="phone-error" role="alert" style="color:#991b1b;font-size:0.78rem;margin:4px 0 0;">{{ $message }}</p>@enderror
            </div>

            <div style="margin-bottom: 16px;">
                <label class="ab-label" for="pet_or_name">Seu primeiro nome ou nome de um dos seus pets *</label>
                <input id="pet_or_name" name="pet_or_name" type="text" class="ab-input" required
                       @error('pet_or_name') aria-invalid="true" aria-describedby="pet_or_name-error" @enderror
                       value="{{ old('pet_or_name') }}" placeholder="Ex.: Maria ou Thor">
                @error('pet_or_name')<p id="pet_or_name-error" role="alert" style="color:#991b1b;font-size:0.78rem;margin:4px 0 0;">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="ab-btn ab-btn-primary ab-btn-block" style="min-height:44px;">
                <i class="fas fa-arrow-right" aria-hidden="true"></i> Continuar para a Loja Online
            </button>
        </form>
    </div>

    <p class="ab-muted" style="text-align:center; font-size:0.8rem;">
        <i class="fas fa-lock" aria-hidden="true"></i> Seus dados são protegidos e usados apenas para identificar seu cadastro na clínica.
    </p>
</div>
@endsection
