@extends('portal.layouts.app', ['title' => 'Editar ' . $pet->name])

@section('content')
@php
    $primary = branding('primary_color', '#455e36');
    $isPending = $pet->isPendingPortalReview();
@endphp

<div class="mb-4">
    <a href="{{ route('portal.pets.show', $pet->id) }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Voltar para a ficha de {{ $pet->name }}
    </a>
</div>

<div class="max-w-3xl mx-auto bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2.5">
            <i class="fas fa-edit" style="color: {{ $primary }}" aria-hidden="true"></i>
            <span>Editar {{ $pet->name }}</span>
        </h1>
        @if(!$isPending)
            <div class="mt-3 rounded-xl bg-blue-50 border border-blue-200 p-3.5 text-xs text-blue-800">
                <i class="fas fa-shield-alt mr-1" aria-hidden="true"></i>
                Este cadastro já foi validado pela clínica. Você pode atualizar foto, cor, pelagem, observações pessoais e preencher campos ainda vazios. Para alterar espécie, sexo ou informações clínicas, solicite diretamente à equipe na clínica.
            </div>
        @endif
    </div>

    <form method="POST" action="{{ route('portal.pets.update', $pet->id) }}" enctype="multipart/form-data" class="space-y-5">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="name">Nome do Pet</label>
                @if($isPending)
                    <input id="name" type="text" name="name" value="{{ old('name', $pet->name) }}" required maxlength="100"
                           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm">
                    @error('name')<p id="name-error" role="alert" class="mt-1 text-xs font-semibold text-[#9B2C2C]">{{ $message }}</p>@enderror
                @else
                    <input id="name" type="text" value="{{ $pet->name }}" disabled class="w-full rounded-xl border border-gray-200 bg-gray-100 px-4 py-2.5 min-h-[44px] text-sm text-gray-500">
                @endif
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="species">Espécie</label>
                @if($isPending)
                    <select id="species" name="species" required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm bg-white">
                        @foreach($speciesOptions as $key => $label)
                            <option value="{{ $key }}" {{ old('species', $pet->species) === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                @else
                    <input id="species" type="text" value="{{ $pet->species_label }}" disabled class="w-full rounded-xl border border-gray-200 bg-gray-100 px-4 py-2.5 min-h-[44px] text-sm text-gray-500">
                @endif
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="breed">Raça</label>
                @if($isPending || empty($pet->breed))
                    <input id="breed" type="text" name="breed" value="{{ old('breed', $pet->breed) }}" maxlength="100"
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm">
                @else
                    <input id="breed" type="text" value="{{ $pet->breed }}" disabled class="w-full rounded-xl border border-gray-200 bg-gray-100 px-4 py-2.5 min-h-[44px] text-sm text-gray-500">
                @endif
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="gender">Sexo</label>
                @if($isPending)
                    <select id="gender" name="gender" required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm bg-white">
                        <option value="male" {{ old('gender', $pet->gender) === 'male' ? 'selected' : '' }}>Macho</option>
                        <option value="female" {{ old('gender', $pet->gender) === 'female' ? 'selected' : '' }}>Fêmea</option>
                    </select>
                @else
                    <input id="gender" type="text" value="{{ $pet->gender_label }}" disabled class="w-full rounded-xl border border-gray-200 bg-gray-100 px-4 py-2.5 min-h-[44px] text-sm text-gray-500">
                @endif
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="birth_date">Data de Nascimento</label>
                @if($isPending || empty($pet->birth_date))
                    <input id="birth_date" type="date" name="birth_date" value="{{ old('birth_date', $pet->birth_date?->toDateString()) }}" max="{{ today()->toDateString() }}"
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm">
                @else
                    <input id="birth_date" type="text" value="{{ $pet->birth_date->format('d/m/Y') }}" disabled class="w-full rounded-xl border border-gray-200 bg-gray-100 px-4 py-2.5 min-h-[44px] text-sm text-gray-500">
                @endif
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="color">Cor</label>
                <input id="color" type="text" name="color" value="{{ old('color', $pet->color) }}" maxlength="50"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="coat">Pelagem</label>
                <input id="coat" type="text" name="coat" value="{{ old('coat', $pet->coat) }}" maxlength="50"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm" placeholder="Ex.: Curta, Longa">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="size">Porte</label>
                @if($isPending || empty($pet->size))
                    <select id="size" name="size" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm bg-white">
                        <option value="">Selecione...</option>
                        @foreach(['mini' => 'Mini', 'small' => 'Pequeno', 'medium' => 'Médio', 'large' => 'Grande', 'giant' => 'Gigante'] as $sKey => $sLabel)
                            <option value="{{ $sKey }}" {{ old('size', $pet->size) === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                        @endforeach
                    </select>
                @else
                    <input id="size" type="text" value="{{ $pet->size_label }}" disabled class="w-full rounded-xl border border-gray-200 bg-gray-100 px-4 py-2.5 min-h-[44px] text-sm text-gray-500">
                @endif
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="microchip_number">Microchip</label>
                @if($isPending || empty($pet->microchip_number))
                    <input id="microchip_number" type="text" name="microchip_number" value="{{ old('microchip_number', $pet->microchip_number) }}" maxlength="50"
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm">
                @else
                    <input id="microchip_number" type="text" value="{{ $pet->microchip_number }}" disabled class="w-full rounded-xl border border-gray-200 bg-gray-100 px-4 py-2.5 min-h-[44px] text-sm text-gray-500">
                @endif
            </div>

            @if($isPending)
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="weight">Peso aproximado (kg)</label>
                    <input id="weight" type="number" step="0.001" min="0.001" max="150" name="weight" value="{{ old('weight', $pet->weight !== null ? number_format((float) $pet->weight, 3, '.', '') : '') }}" placeholder="Ex: 0,250"
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 min-h-[44px] text-sm">
                </div>

                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer min-h-[44px]">
                        <input type="hidden" name="is_neutered" value="0">
                        <input type="checkbox" name="is_neutered" value="1" {{ old('is_neutered', $pet->is_neutered) ? 'checked' : '' }} class="rounded border-gray-300">
                        <span>Pet castrado(a)</span>
                    </label>
                </div>
            @endif

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="photo">Fotografia do Pet</label>
                @if($pet->photo_url)
                    <div class="flex items-center gap-4 mb-2">
                        <img src="{{ $pet->photo_url }}" alt="{{ $pet->name }}" width="64" height="64" loading="lazy" decoding="async" class="w-16 h-16 rounded-full object-cover border">
                        <label class="inline-flex items-center gap-2 text-xs text-red-600 cursor-pointer min-h-[44px]">
                            <input type="checkbox" name="remove_photo" value="1" class="rounded border-gray-300">
                            <span>Remover fotografia atual</span>
                        </label>
                    </div>
                @endif
                <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"
                       class="w-full rounded-xl border border-gray-300 px-3 py-2 min-h-[44px] text-sm bg-gray-50">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="portal_notes">Observações do Tutor</label>
                <textarea id="portal_notes" name="portal_notes" rows="3" maxlength="1000"
                          class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm">{{ old('portal_notes', $pet->portal_notes) }}</textarea>
            </div>
        </div>

        <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
            <a href="{{ route('portal.pets.show', $pet->id) }}" class="inline-flex items-center px-5 py-2.5 min-h-[44px] rounded-xl border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">
                Cancelar
            </a>
            <button type="submit" class="inline-flex items-center px-6 py-2.5 min-h-[44px] rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95 transition" style="background: {{ $primary }}">
                <i class="fas fa-save mr-1.5" aria-hidden="true"></i> Salvar Alterações
            </button>
        </div>
    </form>
</div>
@endsection
