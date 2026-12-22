<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePortalPetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('tutor')->check();
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('weight') && is_string($this->input('weight'))) {
            $this->merge(['weight' => str_replace(',', '.', trim($this->input('weight')))]);
        }
    }

    public function rules(): array
    {
        $speciesKeys = implode(',', array_keys((array) config('species', [])));
        $maxKb = (int) config('portal.pets.photo_max_kb', 4096);

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'species' => ['sometimes', 'required', 'string', 'in:' . $speciesKeys],
            'breed' => ['nullable', 'string', 'max:100'],
            'gender' => ['sometimes', 'required', 'in:male,female'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today', 'after:1980-01-01'],
            'color' => ['nullable', 'string', 'max:50'],
            'coat' => ['nullable', 'string', 'max:50'],
            'size' => ['nullable', 'in:mini,small,medium,large,giant'],
            'weight' => ['nullable', 'numeric', 'min:0.001', 'max:150'],
            'is_neutered' => ['nullable', 'boolean'],
            'microchip_number' => ['nullable', 'string', 'max:50'],
            'portal_notes' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . $maxKb],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do seu pet.',
            'birth_date.before_or_equal' => 'A data de nascimento não pode ser futura.',
            'photo.mimes' => 'A foto deve estar no formato JPG, PNG ou WebP.',
        ];
    }
}
