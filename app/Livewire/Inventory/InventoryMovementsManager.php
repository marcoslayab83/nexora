<?php

namespace App\Livewire\Inventory;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Services\InventoryService;
use App\Support\CurrencyHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Movimientos de Inventario')]
class InventoryMovementsManager extends Component
{
    public string $currency = 'USD';

    public float $rate = 1.0;

    // Movement form
    public string $item_type = 'product'; // product | raw_material

    public ?int $item_id = null;

    public string $direction = 'out'; // in | out

    public string $reason_category = 'merma_vencimiento';

    public string $qty = '1';

    public string $unit_cost_usd = '0';

    public string $notes = '';

    // Filters
    public string $filterType = 'all';

    public string $filterDirection = 'all';

    public string $filterReason = 'all';

    public string $search = '';

    public function mount(): void
    {
        $this->refreshCurrency();
        $this->syncDefaultItem();
    }

    #[On('currency-changed')]
    #[On('rate-updated')]
    public function refreshCurrency(): void
    {
        $this->currency = CurrencyHelper::displayCurrency();
        $this->rate = CurrencyHelper::activeRate();
    }

    public function updatedItemType(): void
    {
        $this->syncDefaultItem();
    }

    public function updatedItemId(): void
    {
        $this->syncCostFromSelectedItem();
    }

    protected function syncDefaultItem(): void
    {
        if ($this->item_type === 'product') {
            $first = Product::query()->where('is_active', true)->orderBy('name')->first();
            $this->item_id = $first?->id;
        } else {
            $first = RawMaterial::query()->where('is_active', true)->orderBy('name')->first();
            $this->item_id = $first?->id;
        }
        $this->syncCostFromSelectedItem();
    }

    protected function syncCostFromSelectedItem(): void
    {
        if (! $this->item_id) {
            $this->unit_cost_usd = '0';

            return;
        }

        if ($this->item_type === 'product') {
            $prod = Product::query()->find($this->item_id);
            $this->unit_cost_usd = (string) round((float) ($prod?->effectiveUnitCostUsd() ?? 0), 4);
        } else {
            $rm = RawMaterial::query()->find($this->item_id);
            $this->unit_cost_usd = (string) round((float) ($rm?->activeCost() ?? 0), 6);
        }
    }

    public function registerMovement(InventoryService $inventoryService): void
    {
        $categories = array_keys(InventoryService::reasonCategories());

        $this->validate([
            'item_type' => ['required', 'in:product,raw_material'],
            'item_id' => ['required', 'integer'],
            'direction' => ['required', 'in:in,out'],
            'reason_category' => ['required', 'in:'.implode(',', $categories)],
            'qty' => ['required', 'numeric', 'gt:0'],
            'unit_cost_usd' => ['required', 'numeric', 'min:0'],
            'notes' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        try {
            DB::transaction(function () use ($inventoryService): void {
                $qtyVal = (float) $this->qty;
                $delta = $this->direction === 'in' ? $qtyVal : -$qtyVal;
                $movementType = $this->direction === 'in' ? 'adjustment_in' : 'adjustment_out';
                $cost = (float) $this->unit_cost_usd;

                if ($this->item_type === 'product') {
                    $product = Product::query()->lockForUpdate()->findOrFail($this->item_id);
                    $inventoryService->recordProductMovement(
                        $product,
                        $delta,
                        $movementType,
                        $cost,
                        'InventoryMovement',
                        $product->id,
                        Auth::id(),
                        $this->notes,
                        $this->reason_category
                    );
                } else {
                    $rm = RawMaterial::query()->lockForUpdate()->findOrFail($this->item_id);
                    $inventoryService->recordRawMaterialMovement(
                        $rm,
                        $delta,
                        $movementType,
                        $cost,
                        'InventoryMovement',
                        $rm->id,
                        Auth::id(),
                        $this->notes,
                        $this->reason_category
                    );
                }
            });

            $this->qty = '1';
            $this->notes = '';
            $this->dispatch('notify', type: 'success', message: 'Movimiento de inventario registrado correctamente.');
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        $products = Product::query()->where('is_active', true)->orderBy('name')->get();
        $rawMaterials = RawMaterial::query()->where('is_active', true)->with('baseUnit')->orderBy('name')->get();

        $selectedItem = null;
        if ($this->item_id) {
            $selectedItem = $this->item_type === 'product'
                ? $products->firstWhere('id', $this->item_id)
                : $rawMaterials->firstWhere('id', $this->item_id);
        }

        $movements = InventoryMovement::query()
            ->with('user')
            ->when($this->filterType !== 'all', fn ($q) => $q->where('inventoriable_type', $this->filterType))
            ->when($this->filterDirection === 'in', fn ($q) => $q->where('qty_delta', '>', 0))
            ->when($this->filterDirection === 'out', fn ($q) => $q->where('qty_delta', '<', 0))
            ->when($this->filterReason !== 'all', fn ($q) => $q->where('reason_category', $this->filterReason))
            ->when($this->search !== '', function ($q): void {
                $term = '%'.$this->search.'%';
                $q->where(function ($sub) use ($term): void {
                    $sub->where('notes', 'like', $term)
                        ->orWhere('movement_type', 'like', $term);
                });
            })
            ->latest('id')
            ->limit(60)
            ->get();

        return view('livewire.inventory.inventory-movements-manager', [
            'products' => $products,
            'rawMaterials' => $rawMaterials,
            'selectedItem' => $selectedItem,
            'reasonCategories' => InventoryService::reasonCategories(),
            'movements' => $movements,
        ]);
    }
}
