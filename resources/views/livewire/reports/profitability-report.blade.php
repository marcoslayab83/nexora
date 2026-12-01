<div class="space-y-6">
    {{-- Header & Period Controls --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Módulo de Reportes Operativos</h1>
            <p class="text-xs text-slate-500">
                Período activo: <strong>{{ \Illuminate\Support\Carbon::parse($startDate)->format('d/m/Y') }}</strong> al <strong>{{ \Illuminate\Support\Carbon::parse($endDate)->format('d/m/Y') }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs no-print">
            <div class="inline-flex rounded-lg bg-slate-200/70 p-1 font-semibold">
                <button type="button" wire:click="setPeriodType('daily')" class="px-2.5 py-1 rounded {{ $periodType === 'daily' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600' }}">Diario</button>
                <button type="button" wire:click="setPeriodType('weekly')" class="px-2.5 py-1 rounded {{ $periodType === 'weekly' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600' }}">Semanal</button>
                <button type="button" wire:click="setPeriodType('monthly')" class="px-2.5 py-1 rounded {{ $periodType === 'monthly' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600' }}">Mensual</button>
                <button type="button" wire:click="setPeriodType('custom')" class="px-2.5 py-1 rounded {{ $periodType === 'custom' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600' }}">Rango</button>
            </div>

            @if($periodType === 'daily' || $periodType === 'weekly')
                <input type="date" wire:model.live="referenceDate" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
            @elseif($periodType === 'monthly')
                <input type="month" wire:model.live="referenceMonth" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
            @else
                <input type="date" wire:model.live="startDate" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                <span class="text-slate-400">a</span>
                <input type="date" wire:model.live="endDate" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
            @endif

            <button type="button" wire:click="exportExcel" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">
                Exportar Excel (.xlsx)
            </button>
            <button type="button" wire:click="exportCsv" class="px-3 py-1.5 rounded-lg bg-teal-700 hover:bg-teal-800 text-white font-semibold">
                CSV
            </button>
            <button type="button" wire:click="exportPdf" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold">
                Descargar PDF
            </button>
            <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-semibold">
                Imprimir
            </button>
        </div>
    </div>

    {{-- Report Type Tabs --}}
    <div class="flex flex-wrap gap-2 text-xs font-bold no-print">
        <button type="button" wire:click="setActiveReport('sales')"
            class="px-4 py-2 rounded-xl border {{ $activeReport === 'sales' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
            Ventas y Rentabilidad ({{ $salesCount }})
        </button>
        <button type="button" wire:click="setActiveReport('purchases')"
            class="px-4 py-2 rounded-xl border {{ $activeReport === 'purchases' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
            Compras y Proveedores ({{ $purchasesCount }})
        </button>
        <button type="button" wire:click="setActiveReport('production')"
            class="px-4 py-2 rounded-xl border {{ $activeReport === 'production' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
            Producción y Mermas ({{ $batchesCount }})
        </button>
        <button type="button" wire:click="setActiveReport('cash')"
            class="px-4 py-2 rounded-xl border {{ $activeReport === 'cash' ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
            Cierres y Efectivo Guardado ({{ $cashClosuresCount }})
        </button>
    </div>

    {{-- SALES REPORT --}}
    @if($activeReport === 'sales')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div>
                <div class="font-bold text-emerald-900">Efectivo Subido / Guardado en Cierres del Período ({{ $cashClosuresCount }})</div>
                <div class="text-emerald-800 mt-0.5">
                    Bolívares guardados: <strong>Bs. {{ number_format((float) $savedCashBsTotal, 2, ',', '.') }}</strong>
                    · Dólares guardados: <strong>${{ number_format((float) $savedCashUsdTotal, 2) }}</strong>
                    · Equivalente total: <strong>{{ \App\Support\CurrencyHelper::format((float) $savedCashUsdEqTotal, $currency, $rate) }}</strong>
                </div>
            </div>
            <button type="button" wire:click="setActiveReport('cash')" class="no-print px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">
                Ver detalle de cierres
            </button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Ingresos Brutos ({{ $salesCount }} ventas)</div>
                <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ \App\Support\CurrencyHelper::format($revenue, $currency, $rate) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Costo Real Acumulado</div>
                <div class="text-2xl font-extrabold text-slate-800 mt-1">{{ \App\Support\CurrencyHelper::format($cost, $currency, $rate) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Ganancia Neta Real</div>
                <div class="text-2xl font-extrabold {{ $profit >= 0 ? 'text-emerald-600' : 'text-rose-600' }} mt-1">{{ \App\Support\CurrencyHelper::format($profit, $currency, $rate) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Margen Neto</div>
                <div class="text-2xl font-extrabold text-indigo-700 mt-1">{{ $margin }}%</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Ventas Reversadas ({{ $reversedCount }})</div>
                <div class="text-2xl font-extrabold text-rose-600 mt-1">{{ \App\Support\CurrencyHelper::format($reversedUsd, $currency, $rate) }}</div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
                <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Rentabilidad por Producto Individual</div>
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-3 py-2">Producto</th>
                            <th class="px-3 py-2">Cant.</th>
                            <th class="px-3 py-2">Venta</th>
                            <th class="px-3 py-2">Costo</th>
                            <th class="px-3 py-2">Ganancia</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($productBreakdown as $row)
                            <tr>
                                <td class="px-3 py-2 font-semibold text-slate-800">{{ $row->description }}</td>
                                <td class="px-3 py-2">{{ (int)$row->qty_sold }}</td>
                                <td class="px-3 py-2">{{ \App\Support\CurrencyHelper::format((float)$row->revenue_usd, $currency, $rate) }}</td>
                                <td class="px-3 py-2 text-slate-500">{{ \App\Support\CurrencyHelper::format((float)$row->cost_usd, $currency, $rate) }}</td>
                                <td class="px-3 py-2 font-bold text-emerald-600">{{ \App\Support\CurrencyHelper::format((float)$row->profit_usd, $currency, $rate) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-slate-400">Sin ventas individuales en el período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="space-y-6">
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
                    <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Ítems Despachados dentro de Combos</div>
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-500 uppercase">
                            <tr>
                                <th class="px-3 py-2">Sabor / Bebida</th>
                                <th class="px-3 py-2">Und. en Combos</th>
                                <th class="px-3 py-2">Costo Real Consumido</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($comboFlavorsSummary as $cf)
                                <tr>
                                    <td class="px-3 py-2 font-semibold">{{ $cf->product_name }}</td>
                                    <td class="px-3 py-2 font-bold">{{ (int)$cf->qty_used }}</td>
                                    <td class="px-3 py-2">{{ \App\Support\CurrencyHelper::format((float)$cf->total_cost_usd, $currency, $rate) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-3 py-6 text-center text-slate-400">Sin combos vendidos en el período.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
                    <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Ingresos por Método de Pago</div>
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-500 uppercase">
                            <tr>
                                <th class="px-3 py-2">Método</th>
                                <th class="px-3 py-2">Monto Original</th>
                                <th class="px-3 py-2">Equivalente</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($paymentBreakdown as $pb)
                                <tr>
                                    <td class="px-3 py-2 font-semibold">{{ $pb->paymentMethod?->name }}</td>
                                    <td class="px-3 py-2">{{ $pb->currency }} {{ number_format((float)$pb->total_original, 2) }}</td>
                                    <td class="px-3 py-2 font-bold text-indigo-700">{{ \App\Support\CurrencyHelper::format((float)$pb->total_usd, $currency, $rate) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-3 py-6 text-center text-slate-400">Sin cobros registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Detalle de Rentabilidad por Combo Mixto Armado</div>
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2">Ticket</th>
                        <th class="px-3 py-2">Combo</th>
                        <th class="px-3 py-2">Sabores Elegidos</th>
                        <th class="px-3 py-2">Precio Promo</th>
                        <th class="px-3 py-2">Costo Exacto</th>
                        <th class="px-3 py-2">Ganancia Real</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($comboSales as $cs)
                        <tr>
                            <td class="px-3 py-2 font-mono">{{ $cs->sale?->invoice_number }}</td>
                            <td class="px-3 py-2 font-bold">{{ $cs->quantity }}x {{ $cs->description }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $cs->comboSelections->map(fn($s) => "{$s->quantity}x {$s->product_name}")->implode(', ') }}</td>
                            <td class="px-3 py-2 font-semibold">{{ \App\Support\CurrencyHelper::format((float)$cs->total_price_usd, $currency, $rate) }}</td>
                            <td class="px-3 py-2 text-slate-500">{{ \App\Support\CurrencyHelper::format((float)$cs->total_cost_usd, $currency, $rate) }}</td>
                            <td class="px-3 py-2 font-bold text-emerald-600">{{ \App\Support\CurrencyHelper::format((float)$cs->profit_usd, $currency, $rate) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-slate-400">Sin combos vendidos en este rango.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- PURCHASES REPORT --}}
    @if($activeReport === 'purchases')
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Facturas de Compra</div>
                <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ $purchasesCount }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Total Invertido en Compras</div>
                <div class="text-2xl font-extrabold text-indigo-700 mt-1">{{ \App\Support\CurrencyHelper::format($purchasesTotalUsd, $currency, $rate) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Proveedores con Compras</div>
                <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ $purchasesBySupplier->count() }}</div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
                <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Compras por Proveedor</div>
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-3 py-2">Proveedor</th>
                            <th class="px-3 py-2">Facturas</th>
                            <th class="px-3 py-2">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($purchasesBySupplier as $supRow)
                            <tr>
                                <td class="px-3 py-2 font-semibold">{{ $supRow->supplier?->name ?? 'Compra Directa' }}</td>
                                <td class="px-3 py-2">{{ (int)$supRow->invoices_count }}</td>
                                <td class="px-3 py-2 font-bold text-indigo-700">{{ \App\Support\CurrencyHelper::format((float)$supRow->total_usd, $currency, $rate) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-slate-400">Sin compras en este período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
                <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Artículos Más Comprados</div>
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-3 py-2">Artículo</th>
                            <th class="px-3 py-2">Tipo</th>
                            <th class="px-3 py-2">Cant. Base</th>
                            <th class="px-3 py-2">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($purchaseItemsBreakdown as $pi)
                            <tr>
                                <td class="px-3 py-2 font-semibold">
                                    {{ $pi->purchasable_type === 'raw_material' ? (\App\Models\RawMaterial::query()->whereKey($pi->purchasable_id)->value('name') ?? '#'.$pi->purchasable_id) : (\App\Models\Product::query()->whereKey($pi->purchasable_id)->value('name') ?? '#'.$pi->purchasable_id) }}
                                </td>
                                <td class="px-3 py-2 text-slate-500">{{ $pi->purchasable_type === 'raw_material' ? 'Materia Prima' : 'Reventa' }}</td>
                                <td class="px-3 py-2">{{ number_format((float)$pi->total_qty_base, 2) }}</td>
                                <td class="px-3 py-2 font-bold">{{ \App\Support\CurrencyHelper::format((float)$pi->total_cost_usd, $currency, $rate) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-6 text-center text-slate-400">Sin ítems comprados en el período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Listado de Facturas de Compra</div>
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2">Fecha</th>
                        <th class="px-3 py-2">Factura</th>
                        <th class="px-3 py-2">Proveedor</th>
                        <th class="px-3 py-2">Moneda Orig.</th>
                        <th class="px-3 py-2">Equivalente</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($purchasesList as $p)
                        <tr>
                            <td class="px-3 py-2 text-slate-500">{{ $p->purchased_at->format('d/m/Y H:i') }}</td>
                            <td class="px-3 py-2 font-mono font-semibold">{{ $p->invoice_number ?? '#'.$p->id }}</td>
                            <td class="px-3 py-2">{{ $p->supplier?->name ?? 'Directa' }}</td>
                            <td class="px-3 py-2">{{ $p->currency }} {{ number_format((float)$p->total_original, 2) }}</td>
                            <td class="px-3 py-2 font-bold text-indigo-700">{{ \App\Support\CurrencyHelper::format((float)$p->total_usd, $currency, $rate) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-slate-400">Sin facturas en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- PRODUCTION REPORT --}}
    @if($activeReport === 'production')
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Lotes Ejecutados</div>
                <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ $batchesCount }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Unidades Producidas (Plan: {{ $plannedQty }})</div>
                <div class="text-2xl font-extrabold text-emerald-600 mt-1">{{ $producedQty }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Merma Total</div>
                <div class="text-2xl font-extrabold text-rose-600 mt-1">{{ $wasteQty }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Costo Total de Producción</div>
                <div class="text-2xl font-extrabold text-indigo-700 mt-1">{{ \App\Support\CurrencyHelper::format($productionCostUsd, $currency, $rate) }}</div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
                <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Producción Agrupada por Producto</div>
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-3 py-2">Producto</th>
                            <th class="px-3 py-2">Lotes</th>
                            <th class="px-3 py-2">Producido</th>
                            <th class="px-3 py-2">Merma</th>
                            <th class="px-3 py-2">Costo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($productionByProduct as $pb)
                            <tr>
                                <td class="px-3 py-2 font-semibold">{{ $pb->product?->name }}</td>
                                <td class="px-3 py-2">{{ (int)$pb->batches_count }}</td>
                                <td class="px-3 py-2 font-bold text-emerald-600">{{ (int)$pb->produced_qty }}</td>
                                <td class="px-3 py-2 text-rose-600">{{ (int)$pb->waste_qty }}</td>
                                <td class="px-3 py-2 font-semibold">{{ \App\Support\CurrencyHelper::format((float)$pb->total_cost_usd, $currency, $rate) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-slate-400">Sin producción registrada en el período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
                <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Consumo de Materia Prima en Lotes</div>
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-3 py-2">Insumo</th>
                            <th class="px-3 py-2">Cantidad Consumida</th>
                            <th class="px-3 py-2">Costo Consumido</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($productionConsumptions as $pc)
                            <tr>
                                <td class="px-3 py-2 font-semibold">{{ $pc->rawMaterial?->name }}</td>
                                <td class="px-3 py-2">{{ number_format((float)$pc->total_qty, 2) }} {{ $pc->rawMaterial?->baseUnit?->symbol }}</td>
                                <td class="px-3 py-2 font-bold text-indigo-700">{{ \App\Support\CurrencyHelper::format((float)$pc->total_cost_usd, $currency, $rate) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-slate-400">Sin consumos en este período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Lotes Detallados</div>
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2">Código Lote</th>
                        <th class="px-3 py-2">Fecha</th>
                        <th class="px-3 py-2">Producto</th>
                        <th class="px-3 py-2">Plan / Prod / Merma</th>
                        <th class="px-3 py-2">Costo Lote</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($productionBatches as $b)
                        <tr>
                            <td class="px-3 py-2 font-mono font-semibold">{{ $b->batch_code }}</td>
                            <td class="px-3 py-2 text-slate-500">{{ $b->produced_at->format('d/m/Y H:i') }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $b->product?->name }}</td>
                            <td class="px-3 py-2">{{ $b->planned_qty }} / <strong class="text-emerald-600">{{ $b->produced_qty }}</strong> / <span class="text-rose-600">{{ $b->waste_qty }}</span></td>
                            <td class="px-3 py-2 font-bold">{{ \App\Support\CurrencyHelper::format((float)$b->total_cost_usd, $currency, $rate) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-slate-400">Sin lotes en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- CASH CLOSURES & SAVED CASH REPORT --}}
    @if($activeReport === 'cash')
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Cierres en el Período</div>
                <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ $cashClosuresCount }}</div>
                <div class="text-[11px] text-slate-400 mt-1">Ventas cierres: ${{ number_format((float) $closuresSalesTotalUsd, 2) }}</div>
            </div>
            <div class="bg-emerald-50 rounded-xl border border-emerald-200 p-4 shadow-sm">
                <div class="text-xs font-semibold text-emerald-800">Subido / Guardado (Bs.)</div>
                <div class="text-2xl font-extrabold text-emerald-900 mt-1">Bs. {{ number_format((float) $savedCashBsTotal, 2, ',', '.') }}</div>
                <div class="text-[11px] text-emerald-700 mt-1">Total efectivo retirado en Bs.</div>
            </div>
            <div class="bg-emerald-50 rounded-xl border border-emerald-200 p-4 shadow-sm">
                <div class="text-xs font-semibold text-emerald-800">Subido / Guardado (USD)</div>
                <div class="text-2xl font-extrabold text-emerald-900 mt-1">${{ number_format((float) $savedCashUsdTotal, 2) }}</div>
                <div class="text-[11px] text-emerald-700 mt-1">Total divisas retiradas</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Equivalente Total Guardado</div>
                <div class="text-2xl font-extrabold text-indigo-700 mt-1">{{ \App\Support\CurrencyHelper::format((float) $savedCashUsdEqTotal, $currency, $rate) }}</div>
                <div class="text-[11px] text-slate-400 mt-1">{{ \App\Support\CurrencyHelper::formatOpposite((float) $savedCashUsdEqTotal, $currency, $rate) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Queda en Caja (Acumulado)</div>
                <div class="text-lg font-extrabold text-blue-800 mt-1">Bs. {{ number_format((float) $retainedCashBsTotal, 2, ',', '.') }}</div>
                <div class="text-xs font-bold text-blue-700">${{ number_format((float) $retainedCashUsdTotal, 2) }}</div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 font-bold text-sm text-slate-900">Detalle de Cierres y Efectivo Subido / Guardado</div>
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2">Cierre</th>
                        <th class="px-3 py-2">Caja / Responsable</th>
                        <th class="px-3 py-2">Contado (Bs / $)</th>
                        <th class="px-3 py-2">Subido / Guardado</th>
                        <th class="px-3 py-2">Queda en Caja</th>
                        <th class="px-3 py-2">Eq. Guardado</th>
                        <th class="px-3 py-2">Ventas / Utilidad</th>
                        <th class="px-3 py-2">Notas</th>
                        <th class="px-3 py-2 text-right no-print">Reporte</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($cashClosures as $cs)
                        <tr>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="font-mono font-bold text-slate-900">#{{ $cs->id }}</div>
                                <div class="text-[11px] text-slate-500">{{ $cs->closed_at?->format('d/m/Y H:i') }}</div>
                            </td>
                            <td class="px-3 py-2">
                                <div class="font-semibold">{{ $cs->cashRegister?->name ?? 'Principal' }}</div>
                                <div class="text-[11px] text-slate-500">{{ $cs->user?->name ?? 'N/A' }}</div>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                Bs {{ number_format((float) ($cs->counted_cash_bs ?? 0), 2, ',', '.') }}
                                / ${{ number_format((float) ($cs->counted_cash_usd ?? 0), 2) }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap font-bold text-emerald-800">
                                Bs {{ number_format((float) ($cs->saved_cash_bs ?? 0), 2, ',', '.') }}
                                / ${{ number_format((float) ($cs->saved_cash_usd ?? 0), 2) }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap text-blue-800 font-semibold">
                                Bs {{ number_format($cs->retainedCashBs(), 2, ',', '.') }}
                                / ${{ number_format($cs->retainedCashUsd(), 2) }}
                            </td>
                            <td class="px-3 py-2 font-bold text-indigo-700 whitespace-nowrap">
                                {{ \App\Support\CurrencyHelper::format($cs->savedTotalUsdEquivalent($rate), $currency, $rate) }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <div class="font-semibold">{{ \App\Support\CurrencyHelper::format((float) $cs->total_sales_usd, $currency, $rate) }}</div>
                                <div class="text-[11px] text-emerald-600 font-bold">Ut: {{ \App\Support\CurrencyHelper::format((float) $cs->estimated_profit_usd, $currency, $rate) }}</div>
                            </td>
                            <td class="px-3 py-2 text-slate-500 max-w-48">{{ $cs->closing_notes ?: '—' }}</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap space-x-1 no-print">
                                <a href="{{ route('cash.closure.print', $cs) }}" target="_blank" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold">Imprimir</a>
                                <a href="{{ route('cash.closure.pdf', $cs) }}" class="px-2 py-1 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-semibold">PDF</a>
                                <a href="{{ route('cash.closure.excel', $cs) }}" class="px-2 py-1 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-semibold">Excel</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-3 py-6 text-center text-slate-400">Sin cierres de caja en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
