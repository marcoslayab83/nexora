<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Cierre de Caja #{{ $session->id }} — {{ $businessName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-900 antialiased p-4 sm:p-8">
    <div class="max-w-4xl mx-auto space-y-5">
        {{-- Action Toolbar (hidden when printing) --}}
        <div class="no-print flex flex-wrap items-center justify-between gap-3 bg-white border border-slate-200 rounded-xl px-4 py-3 shadow-sm">
            <div class="text-xs text-slate-600">
                Reporte de Cierre de Caja <strong>#{{ $session->id }}</strong> ({{ $session->closed_at?->format('d/m/Y H:i') ?? 'En curso' }})
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                <a href="{{ route('cash') }}" class="px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700">
                    Volver a Caja
                </a>
                <a href="{{ route('cash.closure.excel', $session) }}" class="px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white">
                    Descargar Excel (.xlsx)
                </a>
                <a href="{{ route('cash.closure.pdf', $session) }}" class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white">
                    Descargar PDF
                </a>
                <button type="button" onclick="window.print()" class="px-3 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white">
                    Imprimir Reporte
                </button>
            </div>
        </div>

        {{-- Printable Sheet --}}
        <div class="bg-white border border-slate-200 rounded-xl p-6 sm:p-8 shadow-sm space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-slate-800 pb-4">
                <div>
                    <h1 class="text-xl font-black text-slate-900">{{ $businessName }}</h1>
                    @if($businessSlogan)
                        <p class="text-xs text-slate-500">{{ $businessSlogan }}</p>
                    @endif
                    <p class="text-sm font-bold text-indigo-700 mt-1">REPORTE DE CIERRE DE CAJA #{{ $session->id }}</p>
                </div>
                <div class="text-xs text-right space-y-0.5 text-slate-600">
                    <div><strong>Caja:</strong> {{ $session->cashRegister?->name ?? 'Principal' }}</div>
                    <div><strong>Responsable:</strong> {{ $session->user?->name ?? 'N/A' }}</div>
                    <div><strong>Apertura:</strong> {{ $session->opened_at?->format('d/m/Y H:i') }}</div>
                    <div><strong>Cierre:</strong> {{ $session->closed_at?->format('d/m/Y H:i') ?? 'En curso' }}</div>
                    <div><strong>Tasa BCV:</strong> Bs. {{ number_format((float) $rate, 2, ',', '.') }} / $</div>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="text-[11px] text-slate-500">Ventas Brutas ({{ $summary['sales_count'] }} tk)</div>
                    <div class="text-lg font-extrabold text-slate-900">${{ number_format((float) $summary['total_usd'], 2, '.', ',') }}</div>
                    <div class="text-[11px] text-slate-500">Bs. {{ number_format((float) $summary['total_bs'], 2, ',', '.') }}</div>
                </div>
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="text-[11px] text-slate-500">Utilidad Estimada</div>
                    <div class="text-lg font-extrabold text-emerald-700">${{ number_format((float) $summary['net_profit_usd'], 2, '.', ',') }}</div>
                    <div class="text-[11px] text-slate-500">Costo: ${{ number_format((float) $summary['total_cost_usd'], 2, '.', ',') }}</div>
                </div>
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                    <div class="text-[11px] text-emerald-700 font-semibold">Subido / Guardado Bs.</div>
                    <div class="text-lg font-extrabold text-emerald-900">Bs. {{ number_format((float) $saved_cash_bs, 2, ',', '.') }}</div>
                    <div class="text-[11px] text-emerald-700">Retiro a bóveda/gerencia</div>
                </div>
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                    <div class="text-[11px] text-emerald-700 font-semibold">Subido / Guardado USD</div>
                    <div class="text-lg font-extrabold text-emerald-900">${{ number_format((float) $saved_cash_usd, 2, '.', ',') }}</div>
                    <div class="text-[11px] text-emerald-700">Eq. Total: ${{ number_format((float) $saved_total_usd_eq, 2, '.', ',') }}</div>
                </div>
            </div>

            <div>
                <h2 class="text-xs font-bold uppercase tracking-wide text-slate-700 mb-2">1. Arqueo de Efectivo y Custodia</h2>
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-800 text-white">
                            <th class="text-left px-3 py-2 border border-slate-700">Concepto</th>
                            <th class="text-right px-3 py-2 border border-slate-700">Bolívares (Bs.)</th>
                            <th class="text-right px-3 py-2 border border-slate-700">Dólares (USD)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="px-3 py-2 border border-slate-200">Fondo Inicial de Apertura</td>
                            <td class="px-3 py-2 border border-slate-200 text-right">Bs. {{ number_format((float) $session->opening_bs, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 border border-slate-200 text-right">${{ number_format((float) $session->opening_usd, 2, '.', ',') }}</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 border border-slate-200">Efectivo Esperado en Caja (Sistema)</td>
                            <td class="px-3 py-2 border border-slate-200 text-right">Bs. {{ number_format((float) $session->expected_cash_bs, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 border border-slate-200 text-right">${{ number_format((float) $session->expected_cash_usd, 2, '.', ',') }}</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 border border-slate-200">Efectivo Contado Físicamente</td>
                            <td class="px-3 py-2 border border-slate-200 text-right font-semibold">Bs. {{ number_format((float) ($session->counted_cash_bs ?? 0), 2, ',', '.') }}</td>
                            <td class="px-3 py-2 border border-slate-200 text-right font-semibold">${{ number_format((float) ($session->counted_cash_usd ?? 0), 2, '.', ',') }}</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 border border-slate-200">Diferencia (Contado - Esperado)</td>
                            <td class="px-3 py-2 border border-slate-200 text-right">Bs. {{ number_format((float) ($session->difference_bs ?? 0), 2, ',', '.') }}</td>
                            <td class="px-3 py-2 border border-slate-200 text-right">${{ number_format((float) ($session->difference_usd ?? 0), 2, '.', ',') }}</td>
                        </tr>
                        <tr class="bg-emerald-50 font-bold text-emerald-900">
                            <td class="px-3 py-2 border border-emerald-200">Efectivo Subido / Guardado</td>
                            <td class="px-3 py-2 border border-emerald-200 text-right">Bs. {{ number_format((float) $saved_cash_bs, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 border border-emerald-200 text-right">${{ number_format((float) $saved_cash_usd, 2, '.', ',') }}</td>
                        </tr>
                        <tr class="bg-blue-50 font-bold text-blue-900">
                            <td class="px-3 py-2 border border-blue-200">Efectivo que Queda en Caja (Fondo Siguiente)</td>
                            <td class="px-3 py-2 border border-blue-200 text-right">Bs. {{ number_format((float) $retained_cash_bs, 2, ',', '.') }}</td>
                            <td class="px-3 py-2 border border-blue-200 text-right">${{ number_format((float) $retained_cash_usd, 2, '.', ',') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wide text-slate-700 mb-2">2. Recaudación por Método de Pago</h2>
                    <table class="w-full text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-800 text-white">
                                <th class="text-left px-2.5 py-1.5 border border-slate-700">Método</th>
                                <th class="text-right px-2.5 py-1.5 border border-slate-700">Original</th>
                                <th class="text-right px-2.5 py-1.5 border border-slate-700">Eq. USD</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($summary['payments_by_method'] as $pm)
                                <tr>
                                    <td class="px-2.5 py-1.5 border border-slate-200 font-semibold">{{ $pm->paymentMethod?->name }}</td>
                                    <td class="px-2.5 py-1.5 border border-slate-200 text-right">{{ $pm->currency }} {{ number_format((float) $pm->total_original, 2, ',', '.') }}</td>
                                    <td class="px-2.5 py-1.5 border border-slate-200 text-right font-bold">${{ number_format((float) $pm->total_usd, 2, '.', ',') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-2.5 py-3 border border-slate-200 text-center text-slate-400">Sin cobros registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wide text-slate-700 mb-2">3. Movimientos Manuales ({{ $movements->count() }})</h2>
                    <table class="w-full text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-800 text-white">
                                <th class="text-left px-2.5 py-1.5 border border-slate-700">Motivo</th>
                                <th class="text-left px-2.5 py-1.5 border border-slate-700">Tipo</th>
                                <th class="text-right px-2.5 py-1.5 border border-slate-700">Monto</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($movements as $mov)
                                <tr>
                                    <td class="px-2.5 py-1.5 border border-slate-200">{{ $mov->reason }}</td>
                                    <td class="px-2.5 py-1.5 border border-slate-200">{{ $mov->type === 'in' ? 'Entrada' : 'Salida' }}</td>
                                    <td class="px-2.5 py-1.5 border border-slate-200 text-right font-bold">{{ $mov->currency }} {{ number_format((float) $mov->amount, 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-2.5 py-3 border border-slate-200 text-center text-slate-400">Sin movimientos manuales.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <h2 class="text-xs font-bold uppercase tracking-wide text-slate-700 mb-2">4. Detalle de Tickets del Turno ({{ $sales->count() }} completados / {{ $reversed_count }} reversados)</h2>
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-800 text-white">
                            <th class="text-left px-2.5 py-1.5 border border-slate-700">Ticket</th>
                            <th class="text-left px-2.5 py-1.5 border border-slate-700">Hora</th>
                            <th class="text-left px-2.5 py-1.5 border border-slate-700">Cliente</th>
                            <th class="text-right px-2.5 py-1.5 border border-slate-700">Total USD</th>
                            <th class="text-right px-2.5 py-1.5 border border-slate-700">Total Bs.</th>
                            <th class="text-right px-2.5 py-1.5 border border-slate-700">Ganancia</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($sales as $sale)
                            <tr>
                                <td class="px-2.5 py-1.5 border border-slate-200 font-mono font-semibold">{{ $sale->invoice_number }}</td>
                                <td class="px-2.5 py-1.5 border border-slate-200">{{ $sale->sold_at?->format('H:i') }}</td>
                                <td class="px-2.5 py-1.5 border border-slate-200">{{ $sale->customer?->displayName() ?? 'General' }}</td>
                                <td class="px-2.5 py-1.5 border border-slate-200 text-right font-semibold">${{ number_format((float) $sale->total_usd, 2, '.', ',') }}</td>
                                <td class="px-2.5 py-1.5 border border-slate-200 text-right">Bs. {{ number_format((float) $sale->total_bs, 2, ',', '.') }}</td>
                                <td class="px-2.5 py-1.5 border border-slate-200 text-right text-emerald-700 font-semibold">${{ number_format((float) $sale->net_profit_usd, 2, '.', ',') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-2.5 py-3 border border-slate-200 text-center text-slate-400">Sin ventas completadas en este turno.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($session->closing_notes)
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs">
                    <strong>Notas de cierre:</strong> {{ $session->closing_notes }}
                </div>
            @endif

            <div class="grid grid-cols-2 gap-10 pt-8 text-xs text-center text-slate-600">
                <div>
                    <div class="border-t border-slate-400 pt-1.5">Cajero Responsable ({{ $session->user?->name ?? 'N/A' }})</div>
                </div>
                <div>
                    <div class="border-t border-slate-400 pt-1.5">Supervisión / Recibe Efectivo</div>
                </div>
            </div>
        </div>
    </div>

    @if(request()->boolean('autoprint'))
        <script>
            window.addEventListener('load', () => window.print());
        </script>
    @endif
</body>
</html>
