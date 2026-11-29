<?php

namespace App\Livewire\Purchases;

use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\PurchaseInvoiceParserService;
use App\Services\PurchaseService;
use App\Support\CurrencyHelper;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
#[Title('Compras & Proveedores')]
class PurchaseManager extends Component
{
    use WithFileUploads;

    public string $currency = 'USD';

    public float $rate = 1.0;

    public string $entryMode = 'manual'; // manual | csv | ocr

    public ?int $supplier_id = null;

    public string $supplier_name_override = '';

    public string $invoice_number = '';

    public string $purchase_currency = 'USD';

    public string $exchange_rate_bs = '1';

    public string $notes = '';

    /** @var array<int, array<string, mixed>> */
    public array $items = [];

    // CSV bulk import
    public $csvFile = null;

    public string $csvPaste = '';

    // AI OCR bulk import
    public $invoiceFile = null;

    // Admin edit purchase modal
    public bool $showEditModal = false;

    public ?int $editingPurchaseId = null;

    public ?int $edit_supplier_id = null;

    public string $edit_invoice_number = '';

    public string $edit_currency = 'USD';

    public string $edit_exchange_rate_bs = '1';

    public string $edit_notes = '';

    /** @var array<int, array<string, mixed>> */
    public array $editItems = [];

    public string $searchPurchases = '';

    // Supplier quick modal
    public bool $showSupplierModal = false;

    public string $supName = '';

    public string $supTaxId = '';

    public string $supPhone = '';

    public function mount(): void
    {
        $this->refreshCurrency();
        $this->exchange_rate_bs = (string) round($this->rate, 4);
        $this->addLine();
    }

    #[On('currency-changed')]
    #[On('rate-updated')]
    public function refreshCurrency(): void
    {
        $this->currency = CurrencyHelper::displayCurrency();
        $this->rate = CurrencyHelper::activeRate();
    }

    public function setEntryMode(string $mode): void
    {
        if (in_array($mode, ['manual', 'csv', 'ocr'], true)) {
            $this->entryMode = $mode;
        }
    }

    public function addLine(): void
    {
        $firstRm = RawMaterial::query()->where('is_active', true)->orderBy('name')->first();
        $this->items[] = [
            'purchasable_type' => 'raw_material',
            'purchasable_id' => $firstRm?->id ?? '',
            'create_new' => false,
            'new_name' => '',
            'new_sku' => '',
            'new_sale_price_usd' => '',
            'new_category_id' => Category::query()->value('id'),
            'unit_id' => $firstRm?->default_purchase_unit_id ?? Unit::query()->value('id'),
            'qty_purchased' => '1',
            'unit_cost_original' => '0',
        ];
    }

    public function removeLine(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        if (empty($this->items)) {
            $this->addLine();
        }
    }

    public function toggleNewItem(int $index): void
    {
        if (! isset($this->items[$index])) {
            return;
        }
        $current = (bool) ($this->items[$index]['create_new'] ?? false);
        $this->items[$index]['create_new'] = ! $current;
        if (! $current) {
            $this->items[$index]['purchasable_id'] = '';
        } else {
            $this->updatedItems($this->items[$index]['purchasable_type'], "{$index}.purchasable_type");
        }
    }

    public function updatedItems(mixed $value, string $key): void
    {
        if (str_ends_with($key, '.purchasable_type')) {
            $index = (int) explode('.', $key)[0];
            if (! empty($this->items[$index]['create_new'])) {
                return;
            }
            if ($value === 'raw_material') {
                $rm = RawMaterial::query()->where('is_active', true)->orderBy('name')->first();
                $this->items[$index]['purchasable_id'] = $rm?->id ?? '';
                $this->items[$index]['unit_id'] = $rm?->default_purchase_unit_id ?? Unit::query()->value('id');
            } else {
                $prod = Product::query()->where('type', 'resale')->where('is_active', true)->orderBy('name')->first();
                $und = Unit::query()->where('symbol', 'und')->first() ?? Unit::query()->first();
                $this->items[$index]['purchasable_id'] = $prod?->id ?? '';
                $this->items[$index]['unit_id'] = $und?->id ?? '';
            }
        }

        if (str_ends_with($key, '.purchasable_id')) {
            $index = (int) explode('.', $key)[0];
            if (($this->items[$index]['purchasable_type'] ?? '') === 'raw_material' && $value) {
                $rm = RawMaterial::query()->find($value);
                if ($rm) {
                    $this->items[$index]['unit_id'] = $rm->default_purchase_unit_id;
                }
            }
        }
    }

    public function downloadCsvTemplate(PurchaseInvoiceParserService $parser): StreamedResponse
    {
        $csv = $parser->csvTemplate();

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, 'plantilla-factura-nexora.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function parseBulkCsv(PurchaseInvoiceParserService $parser): void
    {
        $content = trim($this->csvPaste);

        if ($this->csvFile) {
            $this->validate([
                'csvFile' => ['file', 'mimes:csv,txt', 'max:2048'],
            ]);
            $content = (string) file_get_contents($this->csvFile->getRealPath());
        }

        if ($content === '') {
            $this->dispatch('notify', type: 'warning', message: 'Sube un archivo CSV o pega las líneas de la factura primero.');

            return;
        }

        $parsed = $parser->parseCsvRows($content);
        if (empty($parsed)) {
            $this->dispatch('notify', type: 'error', message: 'No se detectaron líneas válidas en el CSV.');

            return;
        }

        $this->items = $parsed;
        $this->csvFile = null;
        $this->dispatch('notify', type: 'success', message: count($parsed).' líneas cargadas para revisión. Puedes editar o crear artículos antes de guardar.');
    }

    public function analyzeInvoiceWithAi(PurchaseInvoiceParserService $parser): void
    {
        $this->validate([
            'invoiceFile' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);

        $rawBytes = file_get_contents($this->invoiceFile->getRealPath());
        if ($rawBytes === false) {
            $this->dispatch('notify', type: 'error', message: 'No se pudo leer el archivo subido.');

            return;
        }

        $mime = $this->invoiceFile->getMimeType() ?: 'image/jpeg';
        $result = $parser->parseInvoiceWithAi(base64_encode($rawBytes), $mime, $this->purchase_currency);

        if (! ($result['ok'] ?? false)) {
            $this->dispatch('notify', type: 'error', message: $result['error'] ?? 'No se pudo analizar la factura.');

            return;
        }

        if (! empty($result['supplier_id'])) {
            $this->supplier_id = $result['supplier_id'];
            $this->supplier_name_override = '';
        } elseif (! empty($result['supplier_name'])) {
            $this->supplier_id = null;
            $this->supplier_name_override = $result['supplier_name'];
        }

        if (! empty($result['invoice_number'])) {
            $this->invoice_number = $result['invoice_number'];
        }
        if (! empty($result['currency'])) {
            $this->purchase_currency = $result['currency'];
        }
        if (! empty($result['items'])) {
            $this->items = $result['items'];
        }

        $this->invoiceFile = null;
        $this->dispatch('notify', type: 'success', message: 'Factura leída con IA: '.count($this->items).' ítems precargados. Revisa y confirma.');
    }

    public function savePurchase(PurchaseService $purchaseService): void
    {
        $this->validate([
            'purchase_currency' => ['required', 'in:USD,VES'],
            'exchange_rate_bs' => ['required', 'numeric', 'gt:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.unit_id' => ['required', 'exists:units,id'],
            'items.*.qty_purchased' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost_original' => ['required', 'numeric', 'min:0'],
        ]);

        foreach ($this->items as $idx => $row) {
            $isNew = ! empty($row['create_new']);
            if ($isNew && trim((string) ($row['new_name'] ?? '')) === '') {
                $this->dispatch('notify', type: 'error', message: 'La línea #'.($idx + 1).' marcada como nueva requiere un nombre.');

                return;
            }
            if (! $isNew && empty($row['purchasable_id'])) {
                $this->dispatch('notify', type: 'error', message: 'Debes seleccionar un artículo en la línea #'.($idx + 1).'.');

                return;
            }
        }

        try {
            $purchase = $purchaseService->createPurchase([
                'supplier_id' => $this->supplier_id ?: null,
                'supplier_name' => $this->supplier_name_override ?: null,
                'invoice_number' => $this->invoice_number ?: null,
                'currency' => $this->purchase_currency,
                'exchange_rate_bs' => (float) $this->exchange_rate_bs,
                'notes' => $this->notes ?: null,
            ], $this->items, Auth::id());

            $this->reset(['invoice_number', 'notes', 'items', 'supplier_name_override', 'csvPaste']);
            $this->addLine();
            $this->dispatch('notify', type: 'success', message: "Compra #{$purchase->id} registrada. Costos e inventarios actualizados en cascada.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function openEditPurchase(int $purchaseId): void
    {
        if (! Auth::user()?->isAdmin()) {
            abort(403);
        }

        $purchase = Purchase::query()->with('items')->findOrFail($purchaseId);
        $this->editingPurchaseId = $purchase->id;
        $this->edit_supplier_id = $purchase->supplier_id;
        $this->edit_invoice_number = (string) ($purchase->invoice_number ?? '');
        $this->edit_currency = $purchase->currency;
        $this->edit_exchange_rate_bs = (string) round((float) $purchase->exchange_rate_bs, 4);
        $this->edit_notes = (string) ($purchase->notes ?? '');
        $this->editItems = $purchase->items->map(fn ($it) => [
            'purchasable_type' => $it->purchasable_type,
            'purchasable_id' => $it->purchasable_id,
            'unit_id' => $it->unit_id,
            'qty_purchased' => (string) $it->qty_purchased,
            'unit_cost_original' => (string) $it->unit_cost_original,
        ])->toArray();

        $this->showEditModal = true;
    }

    public function addEditLine(): void
    {
        $firstRm = RawMaterial::query()->where('is_active', true)->orderBy('name')->first();
        $this->editItems[] = [
            'purchasable_type' => 'raw_material',
            'purchasable_id' => $firstRm?->id ?? '',
            'unit_id' => $firstRm?->default_purchase_unit_id ?? Unit::query()->value('id'),
            'qty_purchased' => '1',
            'unit_cost_original' => '0',
        ];
    }

    public function removeEditLine(int $index): void
    {
        unset($this->editItems[$index]);
        $this->editItems = array_values($this->editItems);
    }

    public function saveEditedPurchase(PurchaseService $purchaseService): void
    {
        if (! Auth::user()?->isAdmin()) {
            abort(403);
        }

        $this->validate([
            'edit_currency' => ['required', 'in:USD,VES'],
            'edit_exchange_rate_bs' => ['required', 'numeric', 'gt:0'],
            'editItems' => ['required', 'array', 'min:1'],
            'editItems.*.purchasable_id' => ['required', 'integer'],
            'editItems.*.unit_id' => ['required', 'exists:units,id'],
            'editItems.*.qty_purchased' => ['required', 'numeric', 'gt:0'],
            'editItems.*.unit_cost_original' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $purchase = Purchase::query()->findOrFail($this->editingPurchaseId);
            $purchaseService->updatePurchase($purchase, [
                'supplier_id' => $this->edit_supplier_id ?: null,
                'invoice_number' => $this->edit_invoice_number ?: null,
                'currency' => $this->edit_currency,
                'exchange_rate_bs' => (float) $this->edit_exchange_rate_bs,
                'notes' => $this->edit_notes ?: null,
            ], $this->editItems, Auth::id());

            $this->showEditModal = false;
            $this->editingPurchaseId = null;
            $this->dispatch('notify', type: 'success', message: 'Factura de compra actualizada y costos recalculados.');
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function deletePurchase(int $purchaseId, PurchaseService $purchaseService): void
    {
        if (! Auth::user()?->isAdmin()) {
            abort(403);
        }

        try {
            $purchase = Purchase::query()->findOrFail($purchaseId);
            $purchaseService->deletePurchase($purchase, Auth::id());
            $this->dispatch('notify', type: 'success', message: "Factura de compra #{$purchaseId} eliminada e inventario revertido.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function saveSupplier(): void
    {
        $this->validate([
            'supName' => ['required', 'string', 'max:150'],
        ]);

        $supplier = Supplier::query()->create([
            'name' => $this->supName,
            'tax_id' => $this->supTaxId ?: null,
            'phone' => $this->supPhone ?: null,
        ]);

        $this->supplier_id = $supplier->id;
        $this->reset(['supName', 'supTaxId', 'supPhone', 'showSupplierModal']);
        $this->dispatch('notify', type: 'success', message: 'Proveedor creado.');
    }

    public function render()
    {
        $recentPurchases = Purchase::query()
            ->with(['supplier', 'items'])
            ->when($this->searchPurchases !== '', function ($q): void {
                $term = '%'.$this->searchPurchases.'%';
                $q->where('invoice_number', 'like', $term)
                    ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', $term));
            })
            ->latest('purchased_at')
            ->limit(25)
            ->get();

        return view('livewire.purchases.purchase-manager', [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'rawMaterials' => RawMaterial::query()->where('is_active', true)->with('baseUnit')->orderBy('name')->get(),
            'resaleProducts' => Product::query()->where('type', 'resale')->where('is_active', true)->orderBy('name')->get(),
            'categories' => Category::query()->orderBy('sort_order')->get(),
            'units' => Unit::query()->orderBy('name')->get(),
            'recentPurchases' => $recentPurchases,
        ]);
    }
}
