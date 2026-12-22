<?php

namespace App\Livewire;

use App\Models\Category;
use App\Models\PriceHistory;
use App\Models\Service;
use App\Models\ServicePriceTier;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\On;
use Livewire\Component;

class ServiceForm extends Component
{
    public $serviceId;
    public $name = '';
    public $category_id = '';
    public $description = '';
    public $price = '';
    public $duration = '';
    public $is_active = true;
    public $available_online = false;

    /** @var array<int, array{species: string, size: string, price: string}> */
    public array $tiers = [];

    public $categories = [];

    protected $rules = [
        'name' => 'required|string|max:255',
        'category_id' => 'nullable|exists:categories,id',
        'description' => 'nullable|string',
        'price' => 'required|numeric|min:0',
        'duration' => 'nullable|integer|min:1',
        'is_active' => 'boolean',
        'available_online' => 'boolean',
        'tiers.*.species' => 'required|in:dog,cat,bird,rodent,reptile,other',
        'tiers.*.size' => 'nullable|in:,mini,small,medium,large,giant',
        'tiers.*.price' => 'required|numeric|min:0',
    ];

    public function mount($id = null)
    {
        $this->categories = Category::where('type', 'service')->orderBy('name')->get();
        if ($id) {
            $this->load($id);
        }
    }

    #[On('editService')]
    public function load($id)
    {
        $this->serviceId = $id;
        $service = Service::with('priceTiers')->findOrFail($id);
        $this->name = $service->name;
        $this->category_id = (string) ($service->category_id ?? '');
        $this->description = $service->description ?? '';
        $this->price = (string) $service->price;
        $this->duration = (string) ($service->duration ?? '');
        $this->is_active = (bool) $service->is_active;
        $this->available_online = (bool) ($service->available_online ?? false);
        $this->tiers = $service->priceTiers->map(fn (ServicePriceTier $t) => [
            'species' => (string) $t->species,
            'size' => (string) ($t->size ?? ''),
            'price' => (string) $t->price,
        ])->values()->all();
        $this->categories = Category::where('type', 'service')->orderBy('name')->get();
    }

    #[On('resetForm')]
    public function resetForm()
    {
        $this->serviceId = null;
        $this->name = '';
        $this->category_id = '';
        $this->description = '';
        $this->price = '';
        $this->duration = '';
        $this->is_active = true;
        $this->available_online = false;
        $this->tiers = [];
        $this->categories = Category::where('type', 'service')->orderBy('name')->get();
        $this->resetValidation();
    }

    public function addTier(): void
    {
        $this->tiers[] = [
            'species' => 'dog',
            'size' => '',
            'price' => (string) ($this->price ?: '0.00'),
        ];
    }

    public function removeTier(int $index): void
    {
        if (isset($this->tiers[$index])) {
            unset($this->tiers[$index]);
            $this->tiers = array_values($this->tiers);
        }
    }

    public function save()
    {
        foreach (['description', 'duration'] as $f) {
            $this->$f = $this->$f !== '' && $this->$f !== null ? $this->$f : null;
        }
        $this->category_id = $this->category_id ?: null;
        $this->is_active = (bool) $this->is_active;
        $this->available_online = (bool) $this->available_online;
        $this->validate();

        $data = [
            'name' => $this->name,
            'category_id' => $this->category_id,
            'description' => $this->description,
            'price' => $this->price,
            'duration' => $this->duration,
            'is_active' => $this->is_active,
        ];

        if (Schema::hasColumn('services', 'available_online')) {
            $data['available_online'] = $this->available_online;
        }

        if ($this->serviceId) {
            $service = Service::findOrFail($this->serviceId);
            $oldPrice = round((float) $service->price, 2);
            $newPrice = round((float) $this->price, 2);
            $service->update($data);

            if ($oldPrice !== $newPrice && Schema::hasTable('price_histories')) {
                PriceHistory::create([
                    'branch_id' => auth()->user()?->branch_id,
                    'item_type' => 'service',
                    'item_id' => $service->id,
                    'item_name' => $service->name,
                    'field_changed' => 'price',
                    'old_price' => $oldPrice,
                    'new_price' => $newPrice,
                    'delta_percent' => $oldPrice > 0 ? round((($newPrice - $oldPrice) / $oldPrice) * 100, 2) : null,
                    'reason' => 'Alteração individual no cadastro de serviços',
                    'changed_by' => auth()->id(),
                    'changed_at' => now(),
                ]);
            }
        } else {
            $service = Service::create($data);
        }

        // Sincronizar faixas de preço por espécie/porte (ServicePriceTier)
        $service->priceTiers()->delete();
        $seen = [];
        foreach ($this->tiers as $tier) {
            $species = trim((string) ($tier['species'] ?? ''));
            $size = trim((string) ($tier['size'] ?? '')) ?: null;
            $key = $species . '|' . ($size ?? '*');
            if ($species === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            ServicePriceTier::create([
                'service_id' => $service->id,
                'species' => $species,
                'size' => $size,
                'price' => round((float) ($tier['price'] ?? 0), 2),
            ]);
        }

        $this->dispatch('service-saved');
        $this->dispatch('close-modal');
    }

    public function render()
    {
        return view('livewire.service-form');
    }
}
