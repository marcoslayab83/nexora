<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte Operativo ({{ strtoupper($activeReport) }}) — {{ $businessName }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #0f172a; font-size: 10px; line-height: 1.4; margin: 0; padding: 18px; }
        .header { border-bottom: 2px solid #1e293b; padding-bottom: 8px; margin-bottom: 12px; }
        .brand { font-size: 16px; font-weight: bold; }
        .subtitle { font-size: 11px; font-weight: bold; color: #4338ca; margin-top: 3px; }
        .meta { font-size: 9px; color: #475569; margin-top: 3px; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 12px; }
        table.data th { background: #1e293b; color: #ffffff; text-align: left; padding: 5px; font-size: 9px; }
        table.data td { padding: 4px 5px; border: 1px solid #e2e8f0; font-size: 9px; }
        .num { text-align: right; }
        .saved-banner { border: 1px solid #a7f3d0; background: #ecfdf5; padding: 8px 10px; margin-bottom: 10px; color: #065f46; }
        .section-title { font-size: 11px; font-weight: bold; color: #1e293b; margin-top: 10px; border-left: 3px solid #4338ca; padding-left: 6px; }
    </style>
</head>
<body>
    @php
        $titles = [
            'sales' => 'Ventas, Rentabilidad y Efectivo Guardado',
            'purchases' => 'Compras y Proveedores',
            'production' => 'Producción y Mermas',
            'cash' => 'Cierres de Caja y Efectivo Subido / Guardado',
        ];
    @endphp
    <div class="header">
        <div class="brand">{{ $businessName }}</div>
        <div class="subtitle">REPORTE: {{ strtoupper($titles[$activeReport] ?? $activeReport) }}</div>
        <div class="meta">
            Período: {{ \Illuminate\Support\Carbon::parse($startDate)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($endDate)->format('d/m/Y') }}
            · Generado: {{ now()->format('d/m/Y H:i') }}
            · Tasa activa: Bs. {{ number_format((float) $rate, 2, ',', '.') }} / $
        </div>
    </div>

    <div class="saved-banner">
        <strong>Efectivo Subido / Guardado en Cierres ({{ $cashClosuresCount }}):</strong>
        Bs. {{ number_format((float) $savedCashBsTotal, 2, ',', '.') }}
        &nbsp;|&nbsp; USD: ${{ number_format((float) $savedCashUsdTotal, 2, '.', ',') }}
        &nbsp;|&nbsp; Eq. Total: ${{ number_format((float) $savedCashUsdEqTotal, 2, '.', ',') }}
        &nbsp;|&nbsp; Queda en Caja: Bs. {{ number_format((float) $retainedCashBsTotal, 2, ',', '.') }} / ${{ number_format((float) $retainedCashUsdTotal, 2, '.', ',') }}
    </div>

    @if($activeReport === 'cash')
        <div class="section-title">Cierres de Caja Registrados en el Período</div>
        <table class="data">
            <thead>
                <tr>
                    <th>Cierre</th>
                    <th>Caja / Responsable</th>
                    <th class="num">Contado Bs / USD</th>
                    <th class="num">Subido/Guardado Bs</th>
                    <th class="num">Subido/Guardado USD</th>
                    <th class="num">En Caja</th>
                    <th class="num">Ventas USD</th>
                    <th class="num">Utilidad USD</th>
                </tr>
            </thead>
            <tbody>
                @forelse($cashClosures as $cs)
                    <tr>
                        <td>#{{ $cs->id }} · {{ $cs->closed_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $cs->cashRegister?->name ?? 'Principal' }}<br>{{ $cs->user?->name ?? 'N/A' }}</td>
                        <td class="num">Bs. {{ number_format((float) ($cs->counted_cash_bs ?? 0), 2, ',', '.') }} / ${{ number_format((float) ($cs->counted_cash_usd ?? 0), 2, '.', ',') }}</td>
                        <td class="num"><strong>Bs. {{ number_format((float) ($cs->saved_cash_bs ?? 0), 2, ',', '.') }}</strong></td>
                        <td class="num"><strong>${{ number_format((float) ($cs->saved_cash_usd ?? 0), 2, '.', ',') }}</strong></td>
                        <td class="num">Bs. {{ number_format($cs->retainedCashBs(), 2, ',', '.') }} / ${{ number_format($cs->retainedCashUsd(), 2, '.', ',') }}</td>
                        <td class="num">${{ number_format((float) $cs->total_sales_usd, 2, '.', ',') }}</td>
                        <td class="num">${{ number_format((float) $cs->estimated_profit_usd, 2, '.', ',') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align:center;">Sin cierres de caja en este período.</td></tr>
                @endforelse
            </tbody>
        </table>
    @elseif($activeReport === 'purchases')
        <div class="section-title">Resumen de Compras ({{ $purchasesCount }} facturas · Total ${{ number_format((float) $purchasesTotalUsd, 2, '.', ',') }})</div>
        <table class="data">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Factura</th>
                    <th>Proveedor</th>
                    <th class="num">Original</th>
                    <th class="num">Equivalente USD</th>
                </tr>
            </thead>
            <tbody>
                @forelse($purchasesList as $p)
                    <tr>
                        <td>{{ $p->purchased_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $p->invoice_number ?? '#'.$p->id }}</td>
                        <td>{{ $p->supplier?->name ?? 'Directa' }}</td>
                        <td class="num">{{ $p->currency }} {{ number_format((float) $p->total_original, 2, ',', '.') }}</td>
                        <td class="num">${{ number_format((float) $p->total_usd, 2, '.', ',') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;">Sin compras en este período.</td></tr>
                @endforelse
            </tbody>
        </table>
    @elseif($activeReport === 'production')
        <div class="section-title">Producción y Mermas ({{ $batchesCount }} lotes · Producido: {{ $producedQty }} · Merma: {{ $wasteQty }})</div>
        <table class="data">
            <thead>
                <tr>
                    <th>Lote</th>
                    <th>Fecha</th>
                    <th>Producto</th>
                    <th class="num">Plan / Prod / Merma</th>
                    <th class="num">Costo USD</th>
                </tr>
            </thead>
            <tbody>
                @forelse($productionBatches as $b)
                    <tr>
                        <td>{{ $b->batch_code }}</td>
                        <td>{{ $b->produced_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $b->product?->name }}</td>
                        <td class="num">{{ $b->planned_qty }} / {{ $b->produced_qty }} / {{ $b->waste_qty }}</td>
                        <td class="num">${{ number_format((float) $b->total_cost_usd, 2, '.', ',') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;">Sin lotes de producción en este período.</td></tr>
                @endforelse
            </tbody>
        </table>
    @else
        <div class="section-title">Ventas ({{ $salesCount }}) — Ingresos: ${{ number_format((float) $revenue, 2, '.', ',') }} · Ganancia: ${{ number_format((float) $profit, 2, '.', ',') }} ({{ $margin }}%)</div>
        <table class="data">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Cant.</th>
                    <th class="num">Venta USD</th>
                    <th class="num">Costo USD</th>
                    <th class="num">Ganancia USD</th>
                </tr>
            </thead>
            <tbody>
                @forelse($productBreakdown as $row)
                    <tr>
                        <td>{{ $row->description }}</td>
                        <td class="num">{{ (int) $row->qty_sold }}</td>
                        <td class="num">${{ number_format((float) $row->revenue_usd, 2, '.', ',') }}</td>
                        <td class="num">${{ number_format((float) $row->cost_usd, 2, '.', ',') }}</td>
                        <td class="num">${{ number_format((float) $row->profit_usd, 2, '.', ',') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;">Sin ventas individuales en el período.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif
</body>
</html>
