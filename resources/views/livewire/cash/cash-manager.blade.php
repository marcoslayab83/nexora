<div class="space-y-6">
    <div>
        <h1 class="text-xl font-bold text-slate-900">Control de Caja y Arqueo (VES / USD)</h1>
        <p class="text-xs text-slate-500">Apertura obligatoria con fondo inicial, movimientos, registro de efectivo subido/guardado y reporte de cierre en PDF/Excel</p>
    </div>

    @if($lastClosedSession)
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-1 text-xs">
                    <div class="text-sm font-extrabold text-emerald-900">
                        Cierre de Caja #{{ $lastClosedSession->id }} generado correctamente
                    </div>
                    <div class="text-emerald-800">
                        Efectivo Subido/Guardado:
                        <strong>Bs. {{ number_format((float) $lastClosedSession->saved_cash_bs, 2, ',', '.') }}</strong>
                        / <strong>${{ number_format((float) $lastClosedSession->saved_cash_usd, 2) }}</strong>
                        · Queda en caja:
                        <strong>Bs. {{ number_format($lastClosedSession->retainedCashBs(), 2, ',', '.') }}</strong>
                        / <strong>${{ number_format($lastClosedSession->retainedCashUsd(), 2) }}</strong>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                    <a href="{{ route('cash.closure.print', ['cashSession' => $lastClosedSession, 'autoprint' => 1]) }}" target="_blank"
                        class="px-3.5 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white shadow-sm">
                        Imprimir Reporte
                    </a>
                    <a href="{{ route('cash.closure.pdf', $lastClosedSession) }}"
                        class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm">
                        Guardar PDF
                    </a>
                    <a href="{{ route('cash.closure.excel', $lastClosedSession) }}"
                        class="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm">
                        Guardar Excel (.xlsx)
                    </a>
                    <button type="button" wire:click="$set('lastClosedSessionId', null)"
                        class="px-2.5 py-2 rounded-lg border border-emerald-300 text-emerald-800 hover:bg-emerald-100">
                        Ocultar
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if(!$openSession)
        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm max-w-lg">
            <h2 class="text-base font-bold text-slate-900">Abrir Jornada de Caja</h2>
            <p class="text-xs text-slate-500 mt-1">Registra el fondo inicial de sencillo en Bolívares y Dólares para habilitar el POS.</p>
            @if($latestClosedSession && ($latestClosedSession->retainedCashBs() > 0 || $latestClosedSession->retainedCashUsd() > 0))
                <div class="mt-3 rounded-lg bg-blue-50 border border-blue-200 p-2.5 text-xs text-blue-900 flex flex-wrap items-center justify-between gap-2">
                    <span>
                        Último cierre (#{{ $latestClosedSession->id }}) dejó en caja:
                        <strong>Bs. {{ number_format($latestClosedSession->retainedCashBs(), 2, ',', '.') }}</strong>
                        / <strong>${{ number_format($latestClosedSession->retainedCashUsd(), 2) }}</strong>
                    </span>
                    <button type="button" wire:click="useLastRetainedAsOpening"
                        class="px-2.5 py-1 rounded bg-blue-600 hover:bg-blue-700 text-white font-semibold">
                        Usar como fondo
                    </button>
                </div>
            @endif
            <form wire:submit="openSession" class="mt-4 space-y-3 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Caja Registradora</label>
                    <select wire:model="cash_register_id" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @foreach($registers as $reg)
                            <option value="{{ $reg->id }}">{{ $reg->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Fondo Inicial (Bs.)</label>
                        <input type="number" step="0.01" min="0" wire:model="opening_bs" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Fondo Inicial (USD $)</label>
                        <input type="number" step="0.01" min="0" wire:model="opening_usd" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                    </div>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm">
                    Abrir Turno de Caja
                </button>
            </form>
        </div>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Efectivo Esperado en Bs.</div>
                <div class="text-xl font-extrabold text-slate-900 mt-1">Bs. {{ number_format((float)$openSession->expected_cash_bs, 2, ',', '.') }}</div>
                <div class="text-[11px] text-slate-400">Fondo inicial: Bs. {{ number_format((float)$openSession->opening_bs, 2, ',', '.') }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Efectivo Esperado en USD</div>
                <div class="text-xl font-extrabold text-slate-900 mt-1">${{ number_format((float)$openSession->expected_cash_usd, 2) }}</div>
                <div class="text-[11px] text-slate-400">Fondo inicial: ${{ number_format((float)$openSession->opening_usd, 2) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Ventas Brutas Turno ({{ $summary['sales_count'] }})</div>
                <div class="text-xl font-extrabold text-indigo-700 mt-1">{{ \App\Support\CurrencyHelper::format($summary['total_usd'], $currency, $rate) }}</div>
                <div class="text-[11px] text-slate-400">Costo merc.: {{ \App\Support\CurrencyHelper::format($summary['total_cost_usd'], $currency, $rate) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                <div class="text-xs text-slate-500">Utilidad Estimada Turno</div>
                <div class="text-xl font-extrabold text-emerald-600 mt-1">{{ \App\Support\CurrencyHelper::format($summary['net_profit_usd'], $currency, $rate) }}</div>
                <div class="text-[11px] text-slate-400">Abierto: {{ $openSession->opened_at->format('d/m H:i') }}</div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Breakdown by payment method --}}
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm text-xs">
                <h3 class="text-sm font-bold text-slate-900 mb-3">Recaudación por Método de Pago</h3>
                <div class="space-y-2">
                    @forelse($summary['payments_by_method'] as $pm)
                        <div class="flex items-center justify-between py-2 border-b border-slate-100">
                            <span class="font-semibold text-slate-700">{{ $pm->paymentMethod?->name }}</span>
                            <div class="text-right">
                                <div class="font-bold text-slate-900">{{ $pm->currency }} {{ number_format((float)$pm->total_original, 2) }}</div>
                                <div class="text-[10px] text-slate-400">Eq. ${{ number_format((float)$pm->total_usd, 2) }}</div>
                            </div>
                        </div>
                    @empty
                        <p class="text-slate-400">Aún no hay cobros en este turno.</p>
                    @endforelse
                </div>
            </div>

            {{-- Cash movements --}}
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm text-xs">
                <h3 class="text-sm font-bold text-slate-900 mb-3">Entradas / Salidas de Caja</h3>
                <form wire:submit="registerMovement" class="space-y-2.5">
                    <div class="grid grid-cols-3 gap-2">
                        <select wire:model="movement_type" class="rounded-lg border border-slate-300 px-2 py-1.5">
                            <option value="out">Salida (-)</option>
                            <option value="in">Entrada (+)</option>
                        </select>
                        <select wire:model="movement_currency" class="rounded-lg border border-slate-300 px-2 py-1.5">
                            <option value="VES">Bs.</option>
                            <option value="USD">USD</option>
                        </select>
                        <input type="number" step="0.01" wire:model="movement_amount" placeholder="Monto" class="rounded-lg border border-slate-300 px-2 py-1.5">
                    </div>
                    <div class="flex gap-2">
                        <input type="text" wire:model="movement_reason" placeholder="Motivo (ej. pago hielo o retiro)" class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5">
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white font-semibold">Registrar</button>
                    </div>
                </form>

                <div class="mt-4 space-y-1.5 max-h-40 overflow-y-auto">
                    @foreach($openSession->movements as $mov)
                        <div class="flex justify-between py-1 border-b border-slate-100">
                            <span>{{ $mov->reason }}</span>
                            <span class="font-bold {{ $mov->type === 'in' ? 'text-emerald-600' : 'text-rose-600' }}">
                                {{ $mov->type === 'in' ? '+' : '-' }}{{ $mov->currency }} {{ number_format((float)$mov->amount, 2) }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Close Shift --}}
            @php
                $remainingBs = round((float) $counted_cash_bs - (float) $saved_cash_bs, 2);
                $remainingUsd = round((float) $counted_cash_usd - (float) $saved_cash_usd, 2);
            @endphp
            <div class="bg-white rounded-xl border border-rose-200 p-5 shadow-sm text-xs">
                <h3 class="text-sm font-bold text-rose-800 mb-3">Arqueo y Cierre de Jornada</h3>
                <form wire:submit="closeSession" class="space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Efectivo Contado (Bs.)</label>
                            <input type="number" step="0.01" min="0" wire:model.live="counted_cash_bs" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Efectivo Contado (USD)</label>
                            <input type="number" step="0.01" min="0" wire:model.live="counted_cash_usd" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                        </div>
                    </div>

                    <div class="rounded-lg bg-emerald-50/80 border border-emerald-200 p-3 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-emerald-900">Efectivo Subido / Guardado</span>
                            <button type="button" wire:click="fillSavedWithCounted"
                                class="px-2 py-0.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-semibold">
                                Subir todo lo contado
                            </button>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block font-semibold text-emerald-800 mb-1">Subido / Guardado (Bs.)</label>
                                <input type="number" step="0.01" min="0" wire:model.live="saved_cash_bs" class="w-full rounded-lg border border-emerald-300 bg-white px-2.5 py-1.5" required>
                            </div>
                            <div>
                                <label class="block font-semibold text-emerald-800 mb-1">Subido / Guardado (USD)</label>
                                <input type="number" step="0.01" min="0" wire:model.live="saved_cash_usd" class="w-full rounded-lg border border-emerald-300 bg-white px-2.5 py-1.5" required>
                            </div>
                        </div>
                        <div class="flex items-center justify-between text-[11px] pt-1 border-t border-emerald-200">
                            <span class="text-emerald-800 font-medium">Queda en caja (Sencillo):</span>
                            <span class="font-bold {{ ($remainingBs < 0 || $remainingUsd < 0) ? 'text-amber-700' : 'text-emerald-900' }}">
                                Bs. {{ number_format($remainingBs, 2, ',', '.') }} / ${{ number_format($remainingUsd, 2) }}
                            </span>
                        </div>
                        @if($remainingBs < 0 || $remainingUsd < 0)
                            <div class="text-[10px] text-amber-700 font-semibold">
                                Nota: El monto guardado supera el efectivo contado registrado.
                            </div>
                        @endif
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Notas de cierre</label>
                        <input type="text" wire:model="closing_notes" placeholder="Ej. Subido a oficina al cierre" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold">
                        Cerrar Jornada y Generar Arqueo
                    </button>
                </form>
            </div>
        </div>
    @endif

    {{-- History --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <div class="px-4 py-3 border-b border-amber-200 bg-amber-50/80 flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-sm text-amber-950">Historial de Cierres de Caja</span>
                    <span class="px-2 py-0.5 rounded-full bg-amber-200/70 text-amber-900 text-[11px] font-semibold">
                        {{ $historyLabel }} · {{ $closedSessions->count() }} cierre(s)
                    </span>
                </div>
                <div class="text-[11px] text-amber-900 mt-0.5">
                    Vista mensual automática (se limpia al iniciar cada mes) · Subido/Guardado en vista:
                    <strong>Bs. {{ number_format((float) $historySavedBs, 2, ',', '.') }}</strong>
                    / <strong>${{ number_format((float) $historySavedUsd, 2) }}</strong>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <div class="inline-flex rounded-lg bg-amber-100/90 border border-amber-200 p-0.5 font-semibold">
                    <button type="button" wire:click="setHistoryMode('current_month')"
                        class="px-2.5 py-1 rounded-md {{ $historyMode === 'current_month' ? 'bg-amber-600 text-white shadow-sm' : 'text-amber-900 hover:bg-amber-200/60' }}">
                        Mes actual
                    </button>
                    <button type="button" wire:click="setHistoryMode('date')"
                        class="px-2.5 py-1 rounded-md {{ $historyMode === 'date' ? 'bg-amber-600 text-white shadow-sm' : 'text-amber-900 hover:bg-amber-200/60' }}">
                        Por fecha
                    </button>
                    <button type="button" wire:click="setHistoryMode('range')"
                        class="px-2.5 py-1 rounded-md {{ $historyMode === 'range' ? 'bg-amber-600 text-white shadow-sm' : 'text-amber-900 hover:bg-amber-200/60' }}">
                        Por período
                    </button>
                </div>

                @if($historyMode === 'date')
                    <input type="date" wire:model.live="historyDate"
                        class="rounded-lg border border-amber-300 bg-white px-2.5 py-1 text-xs text-slate-800">
                @elseif($historyMode === 'range')
                    <input type="date" wire:model.live="historyStartDate"
                        class="rounded-lg border border-amber-300 bg-white px-2.5 py-1 text-xs text-slate-800">
                    <span class="text-amber-900 font-semibold">al</span>
                    <input type="date" wire:model.live="historyEndDate"
                        class="rounded-lg border border-amber-300 bg-white px-2.5 py-1 text-xs text-slate-800">
                @endif

                @if($historyMode !== 'current_month')
                    <button type="button" wire:click="resetHistoryFilters"
                        class="px-2.5 py-1 rounded-lg border border-amber-300 bg-white hover:bg-amber-100 text-amber-900 font-semibold">
                        Volver al mes actual
                    </button>
                @endif
            </div>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-2.5">Cierre</th>
                    <th class="px-4 py-2.5">Responsable</th>
                    <th class="px-4 py-2.5">Ventas Brutas</th>
                    <th class="px-4 py-2.5">Utilidad Est.</th>
                    <th class="px-4 py-2.5">Subido / Guardado</th>
                    <th class="px-4 py-2.5">En Caja</th>
                    <th class="px-4 py-2.5">Dif. Bs / USD</th>
                    <th class="px-4 py-2.5 text-right">Reporte</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($closedSessions as $cs)
                    <tr>
                        <td class="px-4 py-2.5 text-slate-600 whitespace-nowrap">
                            <span class="font-mono font-semibold text-slate-800">#{{ $cs->id }}</span>
                            · {{ $cs->closed_at?->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-4 py-2.5 font-semibold">{{ $cs->user?->name }}</td>
                        <td class="px-4 py-2.5 font-bold">{{ \App\Support\CurrencyHelper::format((float)$cs->total_sales_usd, $currency, $rate) }}</td>
                        <td class="px-4 py-2.5 font-bold text-emerald-600">{{ \App\Support\CurrencyHelper::format((float)$cs->estimated_profit_usd, $currency, $rate) }}</td>
                        <td class="px-4 py-2.5 font-bold text-emerald-800 whitespace-nowrap">
                            Bs {{ number_format((float)$cs->saved_cash_bs, 2, ',', '.') }} / ${{ number_format((float)$cs->saved_cash_usd, 2) }}
                        </td>
                        <td class="px-4 py-2.5 text-slate-600 whitespace-nowrap">
                            Bs {{ number_format($cs->retainedCashBs(), 2, ',', '.') }} / ${{ number_format($cs->retainedCashUsd(), 2) }}
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap">Bs {{ number_format((float)$cs->difference_bs, 2, ',', '.') }} / ${{ number_format((float)$cs->difference_usd, 2) }}</td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-1">
                            <a href="{{ route('cash.closure.print', $cs) }}" target="_blank"
                                class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold">
                                Imprimir
                            </a>
                            <a href="{{ route('cash.closure.pdf', $cs) }}"
                                class="px-2 py-1 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-semibold">
                                PDF
                            </a>
                            <a href="{{ route('cash.closure.excel', $cs) }}"
                                class="px-2 py-1 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-semibold">
                                Excel
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">Sin cierres registrados en {{ $historyLabel }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
