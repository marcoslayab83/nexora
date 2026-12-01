<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cierre de Caja #{{ $session->id }} — {{ $businessName }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #0f172a; font-size: 11px; line-height: 1.4; margin: 0; padding: 20px; }
        .header { border-bottom: 2px solid #1e293b; padding-bottom: 10px; margin-bottom: 14px; }
        .brand { font-size: 18px; font-weight: bold; color: #1e293b; margin: 0; }
        .slogan { font-size: 9px; color: #64748b; margin-top: 2px; }
        .title-row { margin-top: 6px; font-size: 13px; font-weight: bold; color: #4338ca; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta-table td { padding: 4px 6px; border: 1px solid #e2e8f0; font-size: 10px; }
        .meta-label { color: #475569; font-weight: bold; width: 18%; background: #f8fafc; }
        .section-title { font-size: 12px; font-weight: bold; color: #1e293b; margin: 14px 0 6px 0; border-left: 3px solid #4338ca; padding-left: 6px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.data th { background: #1e293b; color: #ffffff; text-align: left; padding: 6px; font-size: 10px; }
        table.data td { padding: 5px 6px; border: 1px solid #e2e8f0; font-size: 10px; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .highlight-saved td { background: #ecfdf5; font-weight: bold; color: #065f46; border-color: #a7f3d0; }
        .highlight-retained td { background: #eff6ff; font-weight: bold; color: #1e40af; }
        .kpi-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .kpi-table td { width: 25%; border: 1px solid #cbd5e1; padding: 8px; background: #f8fafc; vertical-align: top; }
        .kpi-label { font-size: 9px; color: #64748b; text-transform: uppercase; }
        .kpi-value { font-size: 13px; font-weight: bold; color: #0f172a; margin-top: 3px; }
        .notes-box { border: 1px solid #e2e8f0; background: #f8fafc; padding: 8px; font-size: 10px; margin-top: 8px; }
        .signatures { width: 100%; margin-top: 28px; border-collapse: collapse; }
        .signatures td { width: 45%; text-align: center; padding-top: 28px; font-size: 10px; color: #334155; }
        .sig-line { border-top: 1px solid #64748b; width: 80%; margin: 0 auto 4px auto; }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">{{ $businessName }}</div>
        @if($businessSlogan)
            <div class="slogan">{{ $businessSlogan }}</div>
        @endif
        <div class="title-row">REPORTE OFICIAL DE CIERRE DE CAJA #{{ $session->id }}</div>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Caja:</td>
            <td>{{ $session->cashRegister?->name ?? 'Principal' }}</td>
            <td class="meta-label">Responsable:</td>
            <td>{{ $session->user?->name ?? 'N/A' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Apertura:</td>
            <td>{{ $session->opened_at?->format('d/m/Y H:i') }}</td>
            <td class="meta-label">Cierre:</td>
            <td>{{ $session->closed_at?->format('d/m/Y H:i') ?? 'En curso' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tasa BCV:</td>
            <td>Bs. {{ number_format((float) $rate, 2, ',', '.') }} / USD</td>
            <td class="meta-label">Estado:</td>
            <td>{{ $session->status === 'closed' ? 'Cerrada' : 'Abierta' }}</td>
        </tr>
    </table>

    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-label">Ventas Brutas ({{ $summary['sales_count'] }} tk)</div>
                <div class="kpi-value">${{ number_format((float) $summary['total_usd'], 2, '.', ',') }}</div>
                <div style="font-size: 9px; color: #64748b;">Bs. {{ number_format((float) $summary['total_bs'], 2, ',', '.') }}</div>
            </td>
            <td>
                <div class="kpi-label">Utilidad Estimada</div>
                <div class="kpi-value" style="color: #059669;">${{ number_format((float) $summary['net_profit_usd'], 2, '.', ',') }}</div>
                <div style="font-size: 9px; color: #64748b;">Costo: ${{ number_format((float) $summary['total_cost_usd'], 2, '.', ',') }}</div>
            </td>
            <td>
                <div class="kpi-label">Subido / Guardado Bs.</div>
                <div class="kpi-value" style="color: #047857;">Bs. {{ number_format((float) $saved_cash_bs, 2, ',', '.') }}</div>
                <div style="font-size: 9px; color: #64748b;">Custodia / Bóveda</div>
            </td>
            <td>
                <div class="kpi-label">Subido / Guardado USD</div>
                <div class="kpi-value" style="color: #047857;">${{ number_format((float) $saved_cash_usd, 2, '.', ',') }}</div>
                <div style="font-size: 9px; color: #64748b;">Eq. Total: ${{ number_format((float) $saved_total_usd_eq, 2, '.', ',') }}</div>
            </td>
        </tr>
    </table>

    <div class="section-title">1. Arqueo de Efectivo y Custodia</div>
    <table class="data">
        <thead>
            <tr>
                <th>Concepto</th>
                <th class="num">Bolívares (Bs.)</th>
                <th class="num">Dólares (USD)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Fondo Inicial de Apertura</td>
                <td class="num">Bs. {{ number_format((float) $session->opening_bs, 2, ',', '.') }}</td>
                <td class="num">${{ number_format((float) $session->opening_usd, 2, '.', ',') }}</td>
            </tr>
            <tr>
                <td>Efectivo Esperado en Caja (Sistema)</td>
                <td class="num">Bs. {{ number_format((float) $session->expected_cash_bs, 2, ',', '.') }}</td>
                <td class="num">${{ number_format((float) $session->expected_cash_usd, 2, '.', ',') }}</td>
            </tr>
            <tr>
                <td>Efectivo Contado Físicamente</td>
                <td class="num">Bs. {{ number_format((float) ($session->counted_cash_bs ?? 0), 2, ',', '.') }}</td>
                <td class="num">${{ number_format((float) ($session->counted_cash_usd ?? 0), 2, '.', ',') }}</td>
            </tr>
            <tr>
                <td>Diferencia (Contado - Esperado)</td>
                <td class="num">Bs. {{ number_format((float) ($session->difference_bs ?? 0), 2, ',', '.') }}</td>
                <td class="num">${{ number_format((float) ($session->difference_usd ?? 0), 2, '.', ',') }}</td>
            </tr>
            <tr class="highlight-saved">
                <td>Efectivo Subido / Guardado</td>
                <td class="num">Bs. {{ number_format((float) $saved_cash_bs, 2, ',', '.') }}</td>
                <td class="num">${{ number_format((float) $saved_cash_usd, 2, '.', ',') }}</td>
            </tr>
            <tr class="highlight-retained">
                <td>Efectivo que Queda en Caja (Fondo Siguiente)</td>
                <td class="num">Bs. {{ number_format((float) $retained_cash_bs, 2, ',', '.') }}</td>
                <td class="num">${{ number_format((float) $retained_cash_usd, 2, '.', ',') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-title">2. Recaudación por Método de Pago</div>
    <table class="data">
        <thead>
            <tr>
                <th>Método de Pago</th>
                <th>Moneda</th>
                <th class="num">Monto Original</th>
                <th class="num">Equivalente USD</th>
            </tr>
        </thead>
        <tbody>
            @forelse($summary['payments_by_method'] as $pm)
                <tr>
                    <td>{{ $pm->paymentMethod?->name ?? 'Método' }}</td>
                    <td>{{ $pm->currency }}</td>
                    <td class="num">{{ $pm->currency }} {{ number_format((float) $pm->total_original, 2, ',', '.') }}</td>
                    <td class="num">${{ number_format((float) $pm->total_usd, 2, '.', ',') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" style="text-align:center; color:#64748b;">Sin cobros registrados en este turno.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">3. Entradas y Salidas Manuales de Caja ({{ $movements->count() }})</div>
    <table class="data">
        <thead>
            <tr>
                <th>Hora</th>
                <th>Tipo</th>
                <th>Motivo</th>
                <th>Usuario</th>
                <th class="num">Monto</th>
            </tr>
        </thead>
        <tbody>
            @forelse($movements as $mov)
                <tr>
                    <td>{{ $mov->created_at?->format('d/m H:i') }}</td>
                    <td>{{ $mov->type === 'in' ? 'Entrada (+)' : 'Salida (-)' }}</td>
                    <td>{{ $mov->reason }}</td>
                    <td>{{ $mov->user?->name ?? 'N/A' }}</td>
                    <td class="num">{{ $mov->currency }} {{ number_format((float) $mov->amount, 2, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center; color:#64748b;">Sin movimientos manuales registrados.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">4. Detalle de Tickets del Turno ({{ $sales->count() }} completados / {{ $reversed_count }} reversados)</div>
    <table class="data">
        <thead>
            <tr>
                <th>Ticket</th>
                <th>Hora</th>
                <th>Cliente</th>
                <th class="num">Total USD</th>
                <th class="num">Total Bs.</th>
                <th class="num">Ganancia USD</th>
            </tr>
        </thead>
        <tbody>
            @forelse($sales as $sale)
                <tr>
                    <td>{{ $sale->invoice_number }}</td>
                    <td>{{ $sale->sold_at?->format('H:i') }}</td>
                    <td>{{ $sale->customer?->displayName() ?? 'General' }}</td>
                    <td class="num">${{ number_format((float) $sale->total_usd, 2, '.', ',') }}</td>
                    <td class="num">Bs. {{ number_format((float) $sale->total_bs, 2, ',', '.') }}</td>
                    <td class="num">${{ number_format((float) $sale->net_profit_usd, 2, '.', ',') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center; color:#64748b;">Sin ventas completadas en este turno.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if($session->closing_notes)
        <div class="notes-box">
            <strong>Observaciones de cierre:</strong> {{ $session->closing_notes }}
        </div>
    @endif

    <table class="signatures">
        <tr>
            <td>
                <div class="sig-line"></div>
                <div>Cajero Responsable ({{ $session->user?->name ?? 'N/A' }})</div>
            </td>
            <td style="width:10%;"></td>
            <td>
                <div class="sig-line"></div>
                <div>Supervisión / Recibe Efectivo</div>
            </td>
        </tr>
    </table>
</body>
</html>
