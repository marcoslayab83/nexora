<?php

namespace App\Livewire\Reports;

use App\Models\ProductionBatch;
use App\Models\ProductionConsumption;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleComboSelection;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Support\CurrencyHelper;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
#[Title('Módulo de Reportes')]
class ProfitabilityReport extends Component
{
    public string $currency = 'USD';

    public float $rate = 1.0;

    public string $periodType = 'daily'; // daily | weekly | monthly | custom

    public string $activeReport = 'sales'; // sales | purchases | production

    public string $referenceDate = '';

    public string $referenceMonth = '';

    public string $startDate = '';

    public string $endDate = '';

    public function mount(): void
    {
        $this->refreshCurrency();
        $this->referenceDate = now()->format('Y-m-d');
        $this->referenceMonth = now()->format('Y-m');
        $this->applyPeriodDates();
    }

    #[On('currency-changed')]
    #[On('rate-updated')]
    public function refreshCurrency(): void
    {
        $this->currency = CurrencyHelper::displayCurrency();
        $this->rate = CurrencyHelper::activeRate();
    }

    public function setPeriodType(string $type): void
    {
        if (in_array($type, ['daily', 'weekly', 'monthly', 'custom'], true)) {
            $this->periodType = $type;
            $this->applyPeriodDates();
        }
    }

    public function setActiveReport(string $report): void
    {
        if (in_array($report, ['sales', 'purchases', 'production'], true)) {
            $this->activeReport = $report;
        }
    }

    public function updatedReferenceDate(): void
    {
        $this->applyPeriodDates();
    }

    public function updatedReferenceMonth(): void
    {
        $this->applyPeriodDates();
    }

    protected function applyPeriodDates(): void
    {
        if ($this->periodType === 'daily') {
            $date = Carbon::parse($this->referenceDate ?: now()->format('Y-m-d'));
            $this->startDate = $date->format('Y-m-d');
            $this->endDate = $date->format('Y-m-d');
        } elseif ($this->periodType === 'weekly') {
            $date = Carbon::parse($this->referenceDate ?: now()->format('Y-m-d'));
            $this->startDate = $date->copy()->startOfWeek()->format('Y-m-d');
            $this->endDate = $date->copy()->endOfWeek()->format('Y-m-d');
        } elseif ($this->periodType === 'monthly') {
            $month = Carbon::parse(($this->referenceMonth ?: now()->format('Y-m')).'-01');
            $this->startDate = $month->copy()->startOfMonth()->format('Y-m-d');
            $this->endDate = $month->copy()->endOfMonth()->format('Y-m-d');
        }
    }

    public function exportCsv(): StreamedResponse
    {
        $from = $this->startDate.' 00:00:00';
        $to = $this->endDate.' 23:59:59';
        $filename = "nexora-reporte-{$this->activeReport}-{$this->periodType}-{$this->startDate}-a-{$this->endDate}.csv";

        return response()->streamDownload(function () use ($from, $to): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");

            if ($this->activeReport === 'sales') {
                fputcsv($out, ['Ticket', 'Fecha', 'Canal', 'Cliente', 'Estado', 'Subtotal USD', 'Descuento USD', 'Total USD', 'Total Bs', 'Costo USD', 'Ganancia USD'], ';');
                Sale::query()
                    ->with('customer')
                    ->whereBetween('sold_at', [$from, $to])
                    ->orderBy('sold_at')
                    ->chunk(200, function ($rows) use ($out): void {
                        foreach ($rows as $s) {
                            fputcsv($out, [
                                $s->invoice_number,
                                $s->sold_at->format('Y-m-d H:i'),
                                $s->channel,
                                $s->customer?->displayName() ?? 'General',
                                $s->status,
                                (float) $s->subtotal_usd,
                                (float) $s->discount_usd,
                                (float) $s->total_usd,
                                (float) $s->total_bs,
                                (float) $s->total_cost_usd,
                                (float) $s->net_profit_usd,
                            ], ';');
                        }
                    });
            } elseif ($this->activeReport === 'purchases') {
                fputcsv($out, ['ID', 'Fecha', 'Factura', 'Proveedor', 'Moneda', 'Tasa Bs', 'Total Original', 'Total USD', 'Cant Items'], ';');
                Purchase::query()
                    ->with(['supplier', 'items'])
                    ->whereBetween('purchased_at', [$from, $to])
                    ->orderBy('purchased_at')
                    ->chunk(200, function ($rows) use ($out): void {
                        foreach ($rows as $p) {
                            fputcsv($out, [
                                $p->id,
                                $p->purchased_at->format('Y-m-d H:i'),
                                $p->invoice_number ?? '#'.$p->id,
                                $p->supplier?->name ?? 'Directa',
                                $p->currency,
                                (float) $p->exchange_rate_bs,
                                (float) $p->total_original,
                                (float) $p->total_usd,
                                $p->items->count(),
                            ], ';');
                        }
                    });
            } else {
                fputcsv($out, ['Lote', 'Fecha', 'Producto', 'Responsable', 'Planificado', 'Producido', 'Merma', 'Costo Total USD', 'Costo Unitario USD'], ';');
                ProductionBatch::query()
                    ->with(['product', 'user'])
                    ->whereBetween('produced_at', [$from, $to])
                    ->orderBy('produced_at')
                    ->chunk(200, function ($rows) use ($out): void {
                        foreach ($rows as $b) {
                            fputcsv($out, [
                                $b->batch_code,
                                $b->produced_at->format('Y-m-d H:i'),
                                $b->product?->name ?? '',
                                $b->user?->name ?? '',
                                (int) $b->planned_qty,
                                (int) $b->produced_qty,
                                (int) $b->waste_qty,
                                (float) $b->total_cost_usd,
                                (float) $b->unit_cost_usd,
                            ], ';');
                        }
                    });
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function render()
    {
        $from = $this->startDate.' 00:00:00';
        $to = $this->endDate.' 23:59:59';

        // 1. Sales Data
        $totals = Sale::query()
            ->where('status', 'completed')
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(total_usd), 0) as revenue_usd, COALESCE(SUM(total_cost_usd), 0) as cost_usd, COALESCE(SUM(net_profit_usd), 0) as profit_usd')
            ->first();

        $reversedStats = Sale::query()
            ->where('status', 'reversed')
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw('COUNT(*) as rev_count, COALESCE(SUM(total_usd), 0) as rev_usd')
            ->first();

        $revenue = (float) ($totals->revenue_usd ?? 0);
        $profit = (float) ($totals->profit_usd ?? 0);
        $margin = $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0;

        $productBreakdown = SaleItem::query()
            ->where('item_type', 'product')
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereBetween('sold_at', [$from, $to]))
            ->selectRaw('description, SUM(quantity) as qty_sold, SUM(total_price_usd) as revenue_usd, SUM(total_cost_usd) as cost_usd, SUM(profit_usd) as profit_usd')
            ->groupBy('description')
            ->orderByDesc('profit_usd')
            ->get();

        $comboSales = SaleItem::query()
            ->where('item_type', 'combo')
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereBetween('sold_at', [$from, $to]))
            ->with(['sale', 'comboSelections'])
            ->latest('id')
            ->limit(30)
            ->get();

        $comboFlavorsSummary = SaleComboSelection::query()
            ->whereHas('saleItem.sale', fn ($q) => $q->where('status', 'completed')->whereBetween('sold_at', [$from, $to]))
            ->selectRaw('product_name, SUM(quantity) as qty_used, SUM(total_cost_usd) as total_cost_usd')
            ->groupBy('product_name')
            ->orderByDesc('qty_used')
            ->get();

        $paymentBreakdown = SalePayment::query()
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereBetween('sold_at', [$from, $to]))
            ->with('paymentMethod')
            ->selectRaw('payment_method_id, currency, SUM(amount_original) as total_original, SUM(amount_usd_equivalent) as total_usd')
            ->groupBy('payment_method_id', 'currency')
            ->get();

        // 2. Purchases Data
        $purchaseTotals = Purchase::query()
            ->whereBetween('purchased_at', [$from, $to])
            ->selectRaw('COUNT(*) as purchases_count, COALESCE(SUM(total_usd), 0) as total_usd')
            ->first();

        $purchasesBySupplier = Purchase::query()
            ->whereBetween('purchased_at', [$from, $to])
            ->with('supplier')
            ->selectRaw('supplier_id, COUNT(*) as invoices_count, COALESCE(SUM(total_usd), 0) as total_usd')
            ->groupBy('supplier_id')
            ->orderByDesc('total_usd')
            ->get();

        $purchaseItemsBreakdown = PurchaseItem::query()
            ->whereHas('purchase', fn ($q) => $q->whereBetween('purchased_at', [$from, $to]))
            ->selectRaw('purchasable_type, purchasable_id, SUM(qty_base) as total_qty_base, SUM(total_cost_usd) as total_cost_usd')
            ->groupBy('purchasable_type', 'purchasable_id')
            ->orderByDesc('total_cost_usd')
            ->get();

        $purchasesList = Purchase::query()
            ->with(['supplier', 'items', 'user'])
            ->whereBetween('purchased_at', [$from, $to])
            ->latest('purchased_at')
            ->limit(50)
            ->get();

        // 3. Production Data
        $productionTotals = ProductionBatch::query()
            ->whereBetween('produced_at', [$from, $to])
            ->selectRaw('COUNT(*) as batches_count, COALESCE(SUM(planned_qty), 0) as planned_qty, COALESCE(SUM(produced_qty), 0) as produced_qty, COALESCE(SUM(waste_qty), 0) as waste_qty, COALESCE(SUM(total_cost_usd), 0) as total_cost_usd')
            ->first();

        $productionByProduct = ProductionBatch::query()
            ->whereBetween('produced_at', [$from, $to])
            ->with('product')
            ->selectRaw('product_id, COUNT(*) as batches_count, SUM(produced_qty) as produced_qty, SUM(waste_qty) as waste_qty, SUM(total_cost_usd) as total_cost_usd')
            ->groupBy('product_id')
            ->orderByDesc('produced_qty')
            ->get();

        $productionConsumptions = ProductionConsumption::query()
            ->whereHas('batch', fn ($q) => $q->whereBetween('produced_at', [$from, $to]))
            ->with('rawMaterial.baseUnit')
            ->selectRaw('raw_material_id, SUM(actual_qty) as total_qty, SUM(total_cost_usd) as total_cost_usd')
            ->groupBy('raw_material_id')
            ->orderByDesc('total_cost_usd')
            ->get();

        $productionBatches = ProductionBatch::query()
            ->with(['product', 'user'])
            ->whereBetween('produced_at', [$from, $to])
            ->latest('produced_at')
            ->limit(50)
            ->get();

        return view('livewire.reports.profitability-report', [
            'salesCount' => (int) ($totals->sales_count ?? 0),
            'revenue' => $revenue,
            'cost' => (float) ($totals->cost_usd ?? 0),
            'profit' => $profit,
            'margin' => $margin,
            'reversedCount' => (int) ($reversedStats->rev_count ?? 0),
            'reversedUsd' => (float) ($reversedStats->rev_usd ?? 0),
            'productBreakdown' => $productBreakdown,
            'comboSales' => $comboSales,
            'comboFlavorsSummary' => $comboFlavorsSummary,
            'paymentBreakdown' => $paymentBreakdown,
            'purchasesCount' => (int) ($purchaseTotals->purchases_count ?? 0),
            'purchasesTotalUsd' => (float) ($purchaseTotals->total_usd ?? 0),
            'purchasesBySupplier' => $purchasesBySupplier,
            'purchaseItemsBreakdown' => $purchaseItemsBreakdown,
            'purchasesList' => $purchasesList,
            'batchesCount' => (int) ($productionTotals->batches_count ?? 0),
            'plannedQty' => (int) ($productionTotals->planned_qty ?? 0),
            'producedQty' => (int) ($productionTotals->produced_qty ?? 0),
            'wasteQty' => (int) ($productionTotals->waste_qty ?? 0),
            'productionCostUsd' => (float) ($productionTotals->total_cost_usd ?? 0),
            'productionByProduct' => $productionByProduct,
            'productionConsumptions' => $productionConsumptions,
            'productionBatches' => $productionBatches,
        ]);
    }
}
