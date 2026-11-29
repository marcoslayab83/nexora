<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CostHistory;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseService
{
    public function __construct(
        protected InventoryService $inventoryService,
        protected CostCascadeService $costCascadeService
    ) {}

    /**
     * Creates a purchase invoice, optionally creating new raw materials or resale products on the fly.
     *
     * @param  array{supplier_id?: int|null, supplier_name?: string|null, invoice_number?: string|null, currency: string, exchange_rate_bs?: float|null, notes?: string|null, purchased_at?: mixed}  $header
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createPurchase(array $header, array $items, ?int $userId = null): Purchase
    {
        if (empty($items)) {
            throw new \InvalidArgumentException('La compra debe incluir al menos un ítem.');
        }

        return DB::transaction(function () use ($header, $items, $userId): Purchase {
            $currency = strtoupper($header['currency'] ?? 'USD');
            $rate = (float) ($header['exchange_rate_bs'] ?? ExchangeRate::currentRate('USD'));
            if ($rate <= 0) {
                $rate = 1.0;
            }

            $supplierId = $this->resolveSupplierId($header);

            $purchase = Purchase::query()->create([
                'supplier_id' => $supplierId,
                'user_id' => $userId,
                'invoice_number' => $header['invoice_number'] ?? null,
                'currency' => $currency,
                'exchange_rate_bs' => $rate,
                'total_original' => 0,
                'total_usd' => 0,
                'status' => 'completed',
                'notes' => $header['notes'] ?? null,
                'purchased_at' => $header['purchased_at'] ?? now(),
            ]);

            [$totalOriginal, $totalUsd] = $this->applyPurchaseItems($purchase, $items, $currency, $rate, $userId);

            $purchase->update([
                'total_original' => round($totalOriginal, 2),
                'total_usd' => round($totalUsd, 4),
            ]);

            return $purchase->fresh(['items', 'supplier']);
        });
    }

    /**
     * Updates an existing purchase invoice by reversing its previous stock/cost impact and applying the new items.
     *
     * @param  array{supplier_id?: int|null, supplier_name?: string|null, invoice_number?: string|null, currency: string, exchange_rate_bs?: float|null, notes?: string|null, purchased_at?: mixed}  $header
     * @param  array<int, array<string, mixed>>  $items
     */
    public function updatePurchase(Purchase $purchase, array $header, array $items, ?int $userId = null): Purchase
    {
        if (empty($items)) {
            throw new \InvalidArgumentException('La factura de compra debe incluir al menos un ítem.');
        }

        return DB::transaction(function () use ($purchase, $header, $items, $userId): Purchase {
            $lockedPurchase = Purchase::query()->with('items')->lockForUpdate()->findOrFail($purchase->id);

            $affectedRawMaterialIds = $this->reversePurchaseItems($lockedPurchase, 'purchase_edit_out', $userId);
            $lockedPurchase->items()->delete();

            $currency = strtoupper($header['currency'] ?? $lockedPurchase->currency);
            $rate = (float) ($header['exchange_rate_bs'] ?? $lockedPurchase->exchange_rate_bs);
            if ($rate <= 0) {
                $rate = 1.0;
            }

            $supplierId = array_key_exists('supplier_id', $header) || array_key_exists('supplier_name', $header)
                ? $this->resolveSupplierId($header)
                : $lockedPurchase->supplier_id;

            $lockedPurchase->update([
                'supplier_id' => $supplierId,
                'invoice_number' => $header['invoice_number'] ?? $lockedPurchase->invoice_number,
                'currency' => $currency,
                'exchange_rate_bs' => $rate,
                'notes' => $header['notes'] ?? null,
                'purchased_at' => $header['purchased_at'] ?? $lockedPurchase->purchased_at,
            ]);

            [$totalOriginal, $totalUsd] = $this->applyPurchaseItems($lockedPurchase, $items, $currency, $rate, $userId);

            foreach ($affectedRawMaterialIds as $rmId) {
                if ($rm = RawMaterial::query()->find($rmId)) {
                    $this->costCascadeService->recalculateFromRawMaterial($rm, 'purchase_edit', $lockedPurchase->id);
                }
            }

            $lockedPurchase->update([
                'total_original' => round($totalOriginal, 2),
                'total_usd' => round($totalUsd, 4),
            ]);

            return $lockedPurchase->fresh(['items', 'supplier']);
        });
    }

    /**
     * Deletes a purchase invoice, reverting inventory quantities and recalculating affected costs.
     */
    public function deletePurchase(Purchase $purchase, ?int $userId = null): void
    {
        DB::transaction(function () use ($purchase, $userId): void {
            $lockedPurchase = Purchase::query()->with('items')->lockForUpdate()->findOrFail($purchase->id);

            $affectedRawMaterialIds = $this->reversePurchaseItems($lockedPurchase, 'purchase_delete_out', $userId);

            $lockedPurchase->items()->delete();
            $lockedPurchase->delete();

            foreach ($affectedRawMaterialIds as $rmId) {
                if ($rm = RawMaterial::query()->find($rmId)) {
                    $this->costCascadeService->recalculateFromRawMaterial($rm, 'purchase_delete', $purchase->id);
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $header
     */
    protected function resolveSupplierId(array $header): ?int
    {
        if (! empty($header['supplier_id'])) {
            return (int) $header['supplier_id'];
        }

        $supplierName = trim((string) ($header['supplier_name'] ?? ''));
        if ($supplierName === '') {
            return null;
        }

        $existing = Supplier::query()
            ->whereRaw('LOWER(name) = ?', [Str::lower($supplierName)])
            ->first();

        if ($existing) {
            return $existing->id;
        }

        return Supplier::query()->create([
            'name' => $supplierName,
            'is_active' => true,
        ])->id;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{0: float, 1: float}
     */
    protected function applyPurchaseItems(
        Purchase $purchase,
        array $items,
        string $currency,
        float $rate,
        ?int $userId
    ): array {
        $totalOriginal = 0.0;
        $totalUsd = 0.0;

        foreach ($items as $row) {
            $qtyPurchased = (float) ($row['qty_purchased'] ?? 0);
            $unitCostOriginal = (float) ($row['unit_cost_original'] ?? 0);
            if ($qtyPurchased <= 0 || $unitCostOriginal < 0) {
                throw new \InvalidArgumentException('Cantidad y costo de compra deben ser válidos.');
            }

            $unit = Unit::query()->findOrFail($row['unit_id']);
            $qtyBase = $unit->toBaseQty($qtyPurchased);
            if ($qtyBase <= 0) {
                throw new \InvalidArgumentException('Cantidad base inválida.');
            }

            $lineOriginal = round($qtyPurchased * $unitCostOriginal, 4);
            $lineTotalUsd = $currency === 'VES'
                ? round($lineOriginal / $rate, 4)
                : round($lineOriginal, 4);

            $unitCostUsdPerBase = round($lineTotalUsd / $qtyBase, 6);

            $purchasableType = ($row['purchasable_type'] ?? 'raw_material') === 'product' ? 'product' : 'raw_material';
            $purchasableId = $this->resolveOrCreatePurchasableId($row, $purchasableType, $unit, $unitCostUsdPerBase);

            PurchaseItem::query()->create([
                'purchase_id' => $purchase->id,
                'purchasable_type' => $purchasableType,
                'purchasable_id' => $purchasableId,
                'unit_id' => $unit->id,
                'qty_purchased' => $qtyPurchased,
                'qty_base' => $qtyBase,
                'unit_cost_original' => $unitCostOriginal,
                'unit_cost_usd' => $unitCostUsdPerBase,
                'total_cost_usd' => $lineTotalUsd,
            ]);

            $totalOriginal += $lineOriginal;
            $totalUsd += $lineTotalUsd;

            if ($purchasableType === 'raw_material') {
                $this->processRawMaterialPurchase(
                    $purchasableId,
                    $qtyBase,
                    $unitCostUsdPerBase,
                    $lineTotalUsd,
                    $purchase->id,
                    $userId
                );
            } else {
                $this->processResaleProductPurchase(
                    $purchasableId,
                    $qtyBase,
                    $unitCostUsdPerBase,
                    $lineTotalUsd,
                    $purchase->id,
                    $userId
                );
            }
        }

        return [$totalOriginal, $totalUsd];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function resolveOrCreatePurchasableId(
        array $row,
        string $purchasableType,
        Unit $purchaseUnit,
        float $unitCostUsdPerBase
    ): int {
        if (! empty($row['purchasable_id']) && empty($row['create_new'])) {
            return (int) $row['purchasable_id'];
        }

        $name = trim((string) ($row['new_name'] ?? $row['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Debes seleccionar un artículo o indicar un nombre para crearlo.');
        }

        $sku = trim((string) ($row['new_sku'] ?? $row['sku'] ?? '')) ?: null;

        if ($purchasableType === 'raw_material') {
            $existing = RawMaterial::query()
                ->when($sku, fn ($q) => $q->where('sku', $sku))
                ->orWhereRaw('LOWER(name) = ?', [Str::lower($name)])
                ->first();

            if ($existing) {
                return $existing->id;
            }

            $baseUnitId = $purchaseUnit->rootBaseUnitId();

            return RawMaterial::query()->create([
                'sku' => $sku,
                'name' => $name,
                'base_unit_id' => $baseUnitId,
                'default_purchase_unit_id' => $purchaseUnit->id,
                'stock_qty' => 0,
                'min_stock_qty' => 0,
                'avg_cost_usd' => $unitCostUsdPerBase,
                'last_cost_usd' => $unitCostUsdPerBase,
                'is_active' => true,
            ])->id;
        }

        $existingProd = Product::query()
            ->where('type', 'resale')
            ->where(function ($q) use ($sku, $name): void {
                if ($sku) {
                    $q->where('sku', $sku)->orWhereRaw('LOWER(name) = ?', [Str::lower($name)]);
                } else {
                    $q->whereRaw('LOWER(name) = ?', [Str::lower($name)]);
                }
            })
            ->first();

        if ($existingProd) {
            return $existingProd->id;
        }

        $salePrice = isset($row['new_sale_price_usd']) && is_numeric($row['new_sale_price_usd']) && (float) $row['new_sale_price_usd'] > 0
            ? (float) $row['new_sale_price_usd']
            : round($unitCostUsdPerBase * 1.4, 2);

        $categoryId = ! empty($row['new_category_id'])
            ? (int) $row['new_category_id']
            : Category::query()->value('id');

        return Product::query()->create([
            'category_id' => $categoryId,
            'sku' => $sku,
            'name' => $name,
            'type' => 'resale',
            'stock_qty' => 0,
            'min_stock_qty' => 5,
            'cost_usd' => $unitCostUsdPerBase,
            'avg_stock_cost_usd' => $unitCostUsdPerBase,
            'last_cost_usd' => $unitCostUsdPerBase,
            'sale_price_usd' => $salePrice,
            'is_sellable' => true,
            'is_active' => true,
        ])->id;
    }

    /**
     * Reverses stock and cost impact of existing purchase items prior to update or delete.
     *
     * @return array<int, int>
     */
    protected function reversePurchaseItems(Purchase $purchase, string $movementType, ?int $userId): array
    {
        $affectedRawMaterialIds = [];

        foreach ($purchase->items as $item) {
            $qtyBase = (float) $item->qty_base;
            $unitCost = (float) $item->unit_cost_usd;

            if ($item->purchasable_type === 'raw_material') {
                $rm = RawMaterial::query()->lockForUpdate()->find($item->purchasable_id);
                if (! $rm) {
                    continue;
                }

                $affectedRawMaterialIds[] = $rm->id;
                $currentStock = max(0.0, (float) $rm->stock_qty);
                $oldAvg = (float) $rm->avg_cost_usd;
                $remainingStock = max(0.0, $currentStock - $qtyBase);

                if ($remainingStock > 0) {
                    $remainingValue = max(0.0, ($currentStock * $oldAvg) - (float) $item->total_cost_usd);
                    $newAvg = round($remainingValue / $remainingStock, 6);
                } else {
                    $newAvg = $oldAvg;
                }

                $lastOther = PurchaseItem::query()
                    ->where('purchasable_type', 'raw_material')
                    ->where('purchasable_id', $rm->id)
                    ->where('purchase_id', '!=', $purchase->id)
                    ->latest('id')
                    ->first();

                $rm->update([
                    'avg_cost_usd' => $newAvg,
                    'last_cost_usd' => $lastOther ? (float) $lastOther->unit_cost_usd : $newAvg,
                ]);

                $this->inventoryService->recordRawMaterialMovement(
                    $rm,
                    -$qtyBase,
                    $movementType,
                    $unitCost,
                    'Purchase',
                    $purchase->id,
                    $userId,
                    "Reverso por modificación/eliminación de compra #{$purchase->id}"
                );
            } else {
                $product = Product::query()->lockForUpdate()->find($item->purchasable_id);
                if (! $product) {
                    continue;
                }

                $currentStock = max(0.0, (float) $product->stock_qty);
                $oldAvg = (float) $product->avg_stock_cost_usd;
                $remainingStock = max(0.0, $currentStock - $qtyBase);

                if ($remainingStock > 0) {
                    $remainingValue = max(0.0, ($currentStock * $oldAvg) - (float) $item->total_cost_usd);
                    $newAvg = round($remainingValue / $remainingStock, 6);
                } else {
                    $newAvg = $oldAvg;
                }

                $lastOther = PurchaseItem::query()
                    ->where('purchasable_type', 'product')
                    ->where('purchasable_id', $product->id)
                    ->where('purchase_id', '!=', $purchase->id)
                    ->latest('id')
                    ->first();

                $product->update([
                    'cost_usd' => $newAvg,
                    'avg_stock_cost_usd' => $newAvg,
                    'last_cost_usd' => $lastOther ? (float) $lastOther->unit_cost_usd : $newAvg,
                ]);

                $this->inventoryService->recordProductMovement(
                    $product,
                    -$qtyBase,
                    $movementType,
                    $unitCost,
                    'Purchase',
                    $purchase->id,
                    $userId,
                    "Reverso por modificación/eliminación de compra #{$purchase->id}"
                );
            }
        }

        return array_values(array_unique($affectedRawMaterialIds));
    }

    protected function processRawMaterialPurchase(
        int $rawMaterialId,
        float $qtyBase,
        float $unitCostUsdPerBase,
        float $lineTotalUsd,
        int $purchaseId,
        ?int $userId
    ): void {
        $rm = RawMaterial::query()->lockForUpdate()->findOrFail($rawMaterialId);
        $currentStock = max(0.0, (float) $rm->stock_qty);
        $oldAvg = (float) $rm->avg_cost_usd;

        $newAvg = $currentStock > 0
            ? round((($currentStock * $oldAvg) + $lineTotalUsd) / ($currentStock + $qtyBase), 6)
            : $unitCostUsdPerBase;

        $rm->update([
            'avg_cost_usd' => $newAvg,
            'last_cost_usd' => $unitCostUsdPerBase,
        ]);

        if (abs($oldAvg - $newAvg) > 0.0000005) {
            CostHistory::query()->create([
                'costable_type' => 'raw_material',
                'costable_id' => $rm->id,
                'old_cost_usd' => $oldAvg,
                'new_cost_usd' => $newAvg,
                'trigger_source' => 'purchase',
                'reference_id' => $purchaseId,
                'notes' => "Compra #{$purchaseId}",
                'created_at' => now(),
            ]);
        }

        $this->inventoryService->recordRawMaterialMovement(
            $rm,
            $qtyBase,
            'purchase_in',
            $unitCostUsdPerBase,
            'Purchase',
            $purchaseId,
            $userId,
            "Ingreso por compra #{$purchaseId}"
        );

        $this->costCascadeService->recalculateFromRawMaterial($rm->fresh(), 'purchase', $purchaseId);
    }

    protected function processResaleProductPurchase(
        int $productId,
        float $qtyBase,
        float $unitCostUsdPerBase,
        float $lineTotalUsd,
        int $purchaseId,
        ?int $userId
    ): void {
        $product = Product::query()->lockForUpdate()->findOrFail($productId);
        $currentStock = max(0.0, (float) $product->stock_qty);
        $oldAvg = (float) $product->avg_stock_cost_usd;

        $newAvg = $currentStock > 0
            ? round((($currentStock * $oldAvg) + $lineTotalUsd) / ($currentStock + $qtyBase), 6)
            : $unitCostUsdPerBase;

        $product->update([
            'cost_usd' => $newAvg,
            'avg_stock_cost_usd' => $newAvg,
            'last_cost_usd' => $unitCostUsdPerBase,
        ]);

        if (abs($oldAvg - $newAvg) > 0.0000005) {
            CostHistory::query()->create([
                'costable_type' => 'product',
                'costable_id' => $product->id,
                'old_cost_usd' => $oldAvg,
                'new_cost_usd' => $newAvg,
                'trigger_source' => 'purchase',
                'reference_id' => $purchaseId,
                'notes' => "Compra reventa #{$purchaseId}",
                'created_at' => now(),
            ]);
        }

        $this->inventoryService->recordProductMovement(
            $product,
            $qtyBase,
            'purchase_in',
            $unitCostUsdPerBase,
            'Purchase',
            $purchaseId,
            $userId,
            "Compra reventa #{$purchaseId}"
        );
    }
}
