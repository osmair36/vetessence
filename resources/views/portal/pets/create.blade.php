@extends('portal.layouts.app', ['title' => 'Cadastrar Novo Pet'])

@section('content')
@php($primary = branding('primary_color', '#455e36'))

<div class="mb-4">
    <a href="{{ route('portal.pets.index') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left"></i> Voltar para Meus Pets
    </a>
</div>

<div class="max-w-3xl mx-auto bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2.5">
            <i class="fas fa-paw" style="color: {{ $primary }}"></i>
            <span>Cadastrar Novo Pet</span>
        </h1>
        <p class="text-sm text-gray-500 mt-1">
            Preencha os dados básicos do seu pet. Após o cadastro, a equipe da clínica poderá validar e complementar as informações clínicas.
        </p>
    </div>

    <form method="POST" action="{{ route('portal.pets.store') }}" enctype="multipart/form-data" class="space-y-5">
        @csrf

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="name">Nome do Pet *</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="100"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2"
                       placeholder="Ex.: Thor, Mel, Luna">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="species">Espécie *</label>
                <select id="species" name="species" required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white">
                    <option value="">Selecione...</option>
                    @foreach($speciesOptions as $key => $label)
                        <option value="{{ $key }}" {{ old('species') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="breed">Raça</label>
                <input id="breed" type="text" name="breed" value="{{ old('breed') }}" maxlength="100"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm"
                       placeholder="Ex.: SRD, Shih Tzu, Persa">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="gender">Sexo *</label>
                <select id="gender" name="gender" required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white">
                    <option value="">Selecione...</option>
                    <option value="male" {{ old('gender') === 'male' ? 'selected' : '' }}>Macho</option>
                    <option value="female" {{ old('gender') === 'female' ? 'selected' : '' }}>Fêmea</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="birth_date">Data de Nascimento</label>
                <input id="birth_date" type="date" name="birth_date" value="{{ old('birth_date') }}" max="{{ today()->toDateString() }}"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="color">Cor</label>
                <input id="color" type="text" name="color" value="{{ old('color') }}" maxlength="50"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm"
                       placeholder="Ex.: Caramelo, Preto e branco">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="size">Porte</label>
                <select id="size" name="size" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white">
                    <option value="">Selecione...</option>
                    <option value="mini" {{ old('size') === 'mini' ? 'selected' : '' }}>Mini</option>
                    <option value="small" {{ old('size') === 'small' ? 'selected' : '' }}>Pequeno</option>
                    <option value="medium" {{ old('size') === 'medium' ? 'selected' : '' }}>Médio</option>
                    <option value="large" {{ old('size') === 'large' ? 'selected' : '' }}>Grande</option>
                    <option value="giant" {{ old('size') === 'giant' ? 'selected' : '' }}>Gigante</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="weight">Peso aproximado (kg)</label>
                <input id="weight" type="number" step="0.01" min="0.05" max="150" name="weight" value="{{ old('weight') }}"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm"
                       placeholder="Ex.: 8.50">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="microchip_number">Número do Microchip</label>
                <input id="microchip_number" type="text" name="microchip_number" value="{{ old('microchip_number') }}" maxlength="50"
                       class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm"
                       placeholder="Opcional">
            </div>

            <div class="sm:col-span-2">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                    <input type="checkbox" name="is_neutered" value="1" {{ old('is_neutered') ? 'checked' : '' }} class="rounded border-gray-300">
                    <span>Pet castrado(a)</span>
                </label>
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="photo">Fotografia do Pet (JPG, PNG ou WebP — máx. {{ round((int) config('portal.pets.photo_max_kb', 4096) / 1024, 1) }} MB)</label>
                <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"
                       class="w-full rounded-xl border border-gray-300 px-3 py-2 text-sm bg-gray-50">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="portal_notes">Observações relevantes</label>
                <textarea id="portal_notes" name="portal_notes" rows="3" maxlength="1000"
                          class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm"
                          placeholder="Alergias conhecidas, temperamento, preferências ou informações úteis para o atendimento...">{{ old('portal_notes') }}</textarea>
            </div>
        </div>

        <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
            <a href="{{ route('portal.pets.index') }}" class="px-5 py-2.5 rounded-xl border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">
                Cancelar
            </a>
            <button type="submit" class="px-6 py-2.5 rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95 transition" style="background: {{ $primary }}">
                <i class="fas fa-check mr-1"></i> Salvar Pet
            </button>
        </div>
    </form>
</div>
@endsection
