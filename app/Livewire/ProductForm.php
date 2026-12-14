<?php

namespace App\Livewire;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\ProductExpiryAlertService;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\On;
use Livewire\Component;

class ProductForm extends Component
{
    public $productId;
    public $name = '';
    public $manufacturer = '';
    public $product_type = '';
    public $sku = '';
    public $category_id = '';
    public $supplier_id = '';
    public $cost_price = '';
    public $sale_price = '';
    public $stock = '';
    public $fractional_cost_price = '';
    public $fractional_sale_price = '';
    public $stock_unit = 'un';
    public $dispensing_unit = '';
    public $package_quantity = '';
    public $allows_fractional = false;
    public $requires_container_tracking = false;
    public $opened_use_days = '';
    public $reconstituted_use_days = '';
    public $active_ingredient = '';
    public $presentation = '';
    public $usage_instructions = '';
    public $description = '';
    public $target_species = '';
    public $reapplication_interval = '';
    public $reapplication_unit = '';
    public $dose_schedule_mode = '';
    public $total_doses = '';
    public $booster_interval_value = '';
    public $booster_interval_unit = '';
    public $auto_schedule_remaining_doses = true;
    public $batch_number = '';
    public $lot_number = '';
    public $expiration_date = '';
    public $is_active = true;
    public $available_online = false;

    public $categories = [];
    public $suppliers = [];

    protected function rules()
    {
        $skuUnique = 'nullable|string|max:50|unique:products,sku' . ($this->productId ? ',' . $this->productId : '');

        $rules = [
            'name' => 'required|string|max:255',
            'manufacturer' => 'nullable|string|max:150',
            'product_type' => 'nullable|in:vaccine,dewormer,antiparasitic,medication,food,accessory,other',
            'sku' => $skuUnique,
            'category_id' => 'nullable|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'cost_price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'fractional_cost_price' => 'nullable|numeric|min:0',
            'fractional_sale_price' => 'nullable|numeric|min:0',
            'stock_unit' => 'nullable|in:ml,mg,g,comprimido,dose,un',
            'dispensing_unit' => 'nullable|in:ml,mg,g,comprimido,dose,un',
            'package_quantity' => 'nullable|numeric|gt:0',
            'allows_fractional' => 'boolean',
            'requires_container_tracking' => 'boolean',
            'opened_use_days' => 'nullable|integer|min:1',
            'reconstituted_use_days' => 'nullable|integer|min:1',
            'active_ingredient' => 'nullable|string|max:200',
            'presentation' => 'nullable|string|max:120',
            'usage_instructions' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:2000',
            'target_species' => 'nullable|string|max:50',
            'reapplication_interval' => 'nullable|integer|min:1|max:3650',
            'reapplication_unit' => 'nullable|in:days,weeks,months|required_with:reapplication_interval',
            'dose_schedule_mode' => 'nullable|in:single,fixed_series,recurring,series_then_booster',
            'total_doses' => 'nullable|integer|min:1|max:24',
            'booster_interval_value' => 'nullable|integer|min:1|max:3650',
            'booster_interval_unit' => 'nullable|in:days,weeks,months|required_with:booster_interval_value',
            'auto_schedule_remaining_doses' => 'boolean',
            'batch_number' => 'nullable|string|max:100',
            'lot_number' => 'nullable|string|max:100',
            'expiration_date' => 'nullable|date',
            'is_active' => 'boolean',
            'available_online' => 'boolean',
            'stock' => 'nullable|numeric|min:0',
        ];

        return $rules;
    }

    public function mount($id = null)
    {
        $this->categories = Category::whereIn('type', ['product', 'vaccine'])->orderBy('name')->get();
        $this->suppliers = Supplier::orderBy('name')->get();
        if ($id) {
            $this->load($id);
        }
    }

    #[On('editProduct')]
    public function load($id)
    {
        $this->productId = $id;
        $product = Product::findOrFail($id);
        $this->name = $product->name;
        $this->manufacturer = $product->manufacturer ?? '';
        $this->product_type = $product->product_type ?? '';
        $this->sku = $product->sku ?? '';
        $this->category_id = (string) ($product->category_id ?? '');
        $this->supplier_id = (string) ($product->supplier_id ?? '');
        $this->cost_price = $product->cost_price !== null ? (string) $product->cost_price : '';
        $this->sale_price = $product->sale_price !== null ? (string) $product->sale_price : '';
        $this->stock = $product->stock !== null
            ? rtrim(rtrim(number_format((float) $product->stock, 4, '.', ''), '0'), '.')
            : '0';
        $this->fractional_cost_price = $product->fractional_cost_price !== null ? (string) $product->fractional_cost_price : '';
        $this->fractional_sale_price = $product->fractional_sale_price !== null ? (string) $product->fractional_sale_price : '';
        $this->stock_unit = $product->stock_unit ?? 'un';
        $this->dispensing_unit = $product->dispensing_unit ?? '';
        $this->package_quantity = $product->package_quantity !== null ? (string) $product->package_quantity : '';
        $this->allows_fractional = (bool) $product->allows_fractional;
        $this->requires_container_tracking = (bool) $product->requires_container_tracking;
        $this->opened_use_days = (string) ($product->opened_use_days ?? '');
        $this->reconstituted_use_days = (string) ($product->reconstituted_use_days ?? '');
        $this->active_ingredient = (string) ($product->active_ingredient ?? '');
        $this->presentation = (string) ($product->presentation ?? '');
        $this->usage_instructions = (string) ($product->usage_instructions ?? '');
        $this->description = (string) ($product->description ?? '');
        $this->target_species = (string) ($product->target_species ?? '');
        $this->reapplication_interval = (string) ($product->reapplication_interval ?? '');
        $this->reapplication_unit = (string) ($product->reapplication_unit ?? '');
        $this->dose_schedule_mode = (string) ($product->dose_schedule_mode ?? '');
        $this->total_doses = $product->total_doses !== null ? (string) $product->total_doses : '';
        $this->booster_interval_value = $product->booster_interval_value !== null ? (string) $product->booster_interval_value : '';
        $this->booster_interval_unit = (string) ($product->booster_interval_unit ?? '');
        $this->auto_schedule_remaining_doses = $product->auto_schedule_remaining_doses !== null ? (bool) $product->auto_schedule_remaining_doses : true;
        $this->batch_number = $product->batch_number ?? '';
        $this->lot_number = $product->lot_number ?? '';
        $this->expiration_date = $product->expiration_date ? $product->expiration_date->format('Y-m-d') : '';
        $this->is_active = (bool) $product->is_active;
        $this->available_online = (bool) ($product->available_online ?? false);
        $this->categories = Category::whereIn('type', ['product', 'vaccine'])->orderBy('name')->get();
        $this->suppliers = Supplier::orderBy('name')->get();
    }

    #[On('resetForm')]
    public function resetForm()
    {
        $this->productId = null;
        $this->name = '';
        $this->manufacturer = '';
        $this->product_type = '';
        $this->sku = '';
        $this->category_id = '';
        $this->supplier_id = '';
        $this->cost_price = '';
        $this->sale_price = '';
        $this->fractional_cost_price = '';
        $this->fractional_sale_price = '';
        $this->stock_unit = 'un';
        $this->dispensing_unit = '';
        $this->package_quantity = '';
        $this->allows_fractional = false;
        $this->requires_container_tracking = false;
        $this->opened_use_days = '';
        $this->reconstituted_use_days = '';
        $this->active_ingredient = '';
        $this->presentation = '';
        $this->usage_instructions = '';
        $this->description = '';
        $this->target_species = '';
        $this->reapplication_interval = '';
        $this->reapplication_unit = '';
        $this->dose_schedule_mode = '';
        $this->total_doses = '';
        $this->booster_interval_value = '';
        $this->booster_interval_unit = '';
        $this->auto_schedule_remaining_doses = true;
        $this->stock = '';
        $this->batch_number = '';
        $this->lot_number = '';
        $this->expiration_date = '';
        $this->is_active = true;
        $this->available_online = false;
        $this->categories = Category::whereIn('type', ['product', 'vaccine'])->orderBy('name')->get();
        $this->suppliers = Supplier::orderBy('name')->get();
        $this->resetValidation();
    }

    public function save()
    {
        foreach ([
            'category_id', 'supplier_id', 'sku', 'manufacturer', 'product_type',
            'cost_price', 'sale_price', 'fractional_cost_price', 'fractional_sale_price',
            'dispensing_unit', 'package_quantity', 'opened_use_days', 'reconstituted_use_days',
            'active_ingredient', 'presentation', 'usage_instructions', 'description',
            'target_species', 'reapplication_interval', 'reapplication_unit',
            'dose_schedule_mode', 'total_doses', 'booster_interval_value', 'booster_interval_unit',
            'batch_number', 'lot_number', 'expiration_date', 'stock',
        ] as $field) {
            if (is_string($this->$field) && trim($this->$field) === '') {
                $this->$field = null;
            }
        }

        $this->is_active = (bool) $this->is_active;
        $this->available_online = (bool) $this->available_online;
        $this->validate();

        $data = [
            'name' => trim((string) $this->name),
            'sku' => $this->sku ?: null,
            'category_id' => $this->category_id ?: null,
            'supplier_id' => $this->supplier_id ?: null,
            'cost_price' => $this->cost_price !== null ? $this->cost_price : null,
            'sale_price' => $this->sale_price !== null ? $this->sale_price : null,
            'stock' => $this->stock !== null ? $this->stock : 0,
            'fractional_cost_price' => $this->fractional_cost_price !== null ? $this->fractional_cost_price : null,
            'fractional_sale_price' => $this->fractional_sale_price !== null ? $this->fractional_sale_price : null,
            'stock_unit' => $this->stock_unit ?: 'un',
            'dispensing_unit' => $this->dispensing_unit ?: null,
            'package_quantity' => $this->package_quantity !== null ? $this->package_quantity : 1,
            'allows_fractional' => (bool) $this->allows_fractional,
            'requires_container_tracking' => (bool) $this->requires_container_tracking,
            'opened_use_days' => $this->opened_use_days ?: null,
            'reconstituted_use_days' => $this->reconstituted_use_days ?: null,
            'batch_number' => $this->batch_number ?: null,
            'lot_number' => $this->lot_number ?: null,
            'expiration_date' => $this->expiration_date ?: null,
            'description' => $this->description ?: null,
            'is_active' => $this->is_active,
        ];

        if (Schema::hasColumn('products', 'reapplication_interval')) {
            $data['active_ingredient'] = $this->active_ingredient ?: null;
            $data['target_species'] = $this->target_species ?: null;
            $data['reapplication_interval'] = $this->reapplication_interval !== null ? (int) $this->reapplication_interval : null;
            $data['reapplication_unit'] = $this->reapplication_interval !== null ? ($this->reapplication_unit ?: null) : null;
        }

        if (Schema::hasColumn('products', 'manufacturer')) {
            $data['manufacturer'] = $this->manufacturer ?: null;
            $data['product_type'] = $this->product_type ?: null;
            $data['presentation'] = $this->presentation ?: null;
            $data['usage_instructions'] = $this->usage_instructions ?: null;
        }

        if (Schema::hasColumn('products', 'dose_schedule_mode')) {
            $data['dose_schedule_mode'] = $this->dose_schedule_mode ?: null;
            $data['total_doses'] = $this->total_doses !== null ? (int) $this->total_doses : null;
            $data['booster_interval_value'] = $this->booster_interval_value !== null ? (int) $this->booster_interval_value : null;
            $data['booster_interval_unit'] = $this->booster_interval_value !== null ? ($this->booster_interval_unit ?: null) : null;
            $data['auto_schedule_remaining_doses'] = (bool) $this->auto_schedule_remaining_doses;
        }

        if (Schema::hasColumn('products', 'available_online')) {
            $data['available_online'] = $this->available_online;
        }

        if ($this->productId) {
            $product = Product::findOrFail($this->productId);
            $oldStock = (float) ($product->stock ?? 0);
            $newStock = (float) ($data['stock'] ?? 0);

            $product->update($data);

            if (abs($newStock - $oldStock) > 0.0001) {
                $branchId = auth()->user()?->branch_id
                    ?: \App\Models\Branch::where('is_active', true)->orderByDesc('is_main')->value('id');
                $userId = auth()->id() ?: \App\Models\User::orderBy('id')->value('id');

                if ($userId) {
                    \App\Models\StockMovement::create([
                        'product_id' => $product->id,
                        'branch_id' => $branchId,
                        'user_id' => $userId,
                        'type' => 'adjustment',
                        'quantity' => abs($newStock - $oldStock),
                        'unit' => $product->stock_unit ?: 'un',
                        'balance_after' => $newStock,
                        'notes' => sprintf('Ajuste de estoque na edição do produto (%s → %s)', $oldStock, $newStock),
                    ]);
                }
            }
        } else {
            $product = Product::create($data);
        }

        // Sincroniza alertas de vencimento imediatamente caso possua data de validade
        app(ProductExpiryAlertService::class)->syncForProduct($product);

        $this->dispatch('product-saved');
        $this->dispatch('close-modal');
    }

    public function render()
    {
        return view('livewire.product-form');
    }
}
