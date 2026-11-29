<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Facturas de Venta & Reversos</h1>
            <p class="text-xs text-slate-500">Consulta de tickets emitidos, reverso de ventas en caja abierta y edición/eliminación por Administrador</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <input type="text" wire:model.live="search" placeholder="Buscar ticket o cliente..." class="rounded-lg border border-slate-300 bg-white px-3 py-1.5">
            <select wire:model.live="statusFilter" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                <option value="all">Todos los estados</option>
                <option value="completed">Completadas</option>
                <option value="reversed">Reversadas</option>
            </select>
            <select wire:model.live="channelFilter" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                <option value="all">Todos los canales</option>
                <option value="pos">POS Tienda</option>
                <option value="whatsapp">WhatsApp</option>
            </select>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-2.5">Ticket</th>
                    <th class="px-4 py-2.5">Fecha</th>
                    <th class="px-4 py-2.5">Cliente / Canal</th>
                    <th class="px-4 py-2.5">Caja</th>
                    <th class="px-4 py-2.5">Total</th>
                    <th class="px-4 py-2.5">Estado</th>
                    <th class="px-4 py-2.5 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($sales as $sale)
                    <tr class="{{ $sale->isReversed() ? 'bg-rose-50/40' : '' }}">
                        <td class="px-4 py-2.5 font-mono font-bold text-slate-900">
                            {{ $sale->invoice_number }}
                            <div class="text-[10px] font-sans font-normal text-slate-500">{{ $sale->items->count() }} ítem(s) • {{ $sale->user?->name }}</div>
                        </td>
                        <td class="px-4 py-2.5 text-slate-600">{{ $sale->sold_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2.5">
                            <div>{{ $sale->customer?->displayName() ?? 'Cliente general' }}</div>
                            <span class="text-[10px] uppercase font-bold px-1.5 py-0.5 rounded {{ $sale->channel === 'whatsapp' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                {{ $sale->channel }}
                            </span>
                        </td>
                        <td class="px-4 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $sale->cashSession?->status === 'open' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                {{ $sale->cashSession?->status === 'open' ? 'Caja Abierta' : 'Caja Cerrada' }}
                            </span>
                        </td>
                        <td class="px-4 py-2.5 font-bold text-slate-900">
                            {{ \App\Support\CurrencyHelper::format((float)$sale->total_usd, $currency, $rate) }}
                            <div class="text-[10px] font-normal text-slate-500">
                                {{ $sale->payments->map(fn($p) => $p->paymentMethod?->name.': '.$p->currency.' '.number_format((float)$p->amount_original, 2))->implode(' | ') }}
                            </div>
                        </td>
                        <td class="px-4 py-2.5">
                            @if($sale->isReversed())
                                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-bold text-[10px]">REVERSADA</span>
                                <div class="text-[10px] text-rose-600 mt-0.5">{{ $sale->reversal_reason }}</div>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-bold text-[10px]">COMPLETADA</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-right space-x-1 whitespace-nowrap">
                            @if(!$sale->isReversed() && $sale->cashSession?->status === 'open')
                                <button type="button" wire:click="openReverseModal({{ $sale->id }})" class="px-2.5 py-1 rounded bg-amber-100 text-amber-800 hover:bg-amber-200 font-semibold">
                                    Reversar
                                </button>
                            @endif
                            @if(auth()->user()->isAdmin())
                                <button type="button" wire:click="openEditModal({{ $sale->id }})" class="px-2.5 py-1 rounded bg-indigo-50 text-indigo-700 hover:bg-indigo-100 font-semibold">
                                    Editar
                                </button>
                                <button type="button" wire:click="deleteSale({{ $sale->id }})" wire:confirm="¿Eliminar permanentemente esta factura? Si estaba completada se devolverá el inventario." class="px-2.5 py-1 rounded bg-rose-50 text-rose-700 hover:bg-rose-100 font-semibold">
                                    Eliminar
                                </button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">No hay facturas de venta que coincidan con los filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Reverse Modal --}}
    @if($showReverseModal && $reversingSale)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-5 text-xs space-y-4">
                <h3 class="text-base font-bold text-slate-900">Reversar Venta {{ $reversingSale->invoice_number }}</h3>
                <p class="text-slate-600">
                    Esta acción devolverá todos los productos al inventario, descontará el monto de la caja abierta actual y marcará la factura como <strong>Reversada</strong>.
                </p>
                <form wire:submit="confirmReverseSale" class="space-y-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Motivo del reverso</label>
                        <input type="text" wire:model="reversalReason" placeholder="Ej: Error de cobro, cliente canceló pedido..." class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                        @error('reversalReason') <span class="text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showReverseModal', false)" class="px-3 py-2 rounded-lg border border-slate-300 font-semibold">Cancelar</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold">Confirmar Reverso</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Admin Edit Sale Modal --}}
    @if($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-xl shadow-xl max-w-2xl w-full p-5 max-h-[90vh] overflow-y-auto text-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Editar Factura de Venta (Admin)</h3>
                    <button type="button" wire:click="$set('showEditModal', false)" class="text-lg text-slate-400">&times;</button>
                </div>

                <form wire:submit="saveEditedSale" class="space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Nro. Ticket / Factura</label>
                            <input type="text" wire:model="edit_invoice_number" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                            @error('edit_invoice_number') <span class="text-rose-600">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Fecha / Hora</label>
                            <input type="datetime-local" wire:model="edit_sold_at" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Cliente</label>
                            <select wire:model="edit_customer_id" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="">-- Cliente general --</option>
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->displayName() }} (+{{ $c->phone }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Canal</label>
                                <select wire:model="edit_channel" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                    <option value="pos">POS</option>
                                    <option value="whatsapp">WhatsApp</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Descuento (USD)</label>
                                <input type="number" step="0.01" min="0" wire:model="edit_discount_usd" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2 pt-2">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-700">Pagos Registrados</span>
                            <button type="button" wire:click="addEditPaymentRow" class="px-2 py-1 rounded bg-indigo-50 text-indigo-700 font-semibold">+ Pago</button>
                        </div>
                        @foreach($editPayments as $epIdx => $ep)
                            <div class="grid grid-cols-12 gap-2 items-center bg-slate-50 p-2 rounded border border-slate-200">
                                <select wire:model="editPayments.{{ $epIdx }}.payment_method_id" class="col-span-5 rounded border border-slate-300 bg-white px-2 py-1">
                                    @foreach($paymentMethods as $pm)
                                        <option value="{{ $pm->id }}">{{ $pm->name }} ({{ $pm->currency }})</option>
                                    @endforeach
                                </select>
                                <input type="number" step="0.01" wire:model="editPayments.{{ $epIdx }}.amount_original" class="col-span-3 rounded border border-slate-300 bg-white px-2 py-1">
                                <input type="text" wire:model="editPayments.{{ $epIdx }}.reference_number" placeholder="Referencia" class="col-span-3 rounded border border-slate-300 bg-white px-2 py-1">
                                <button type="button" wire:click="removeEditPaymentRow({{ $epIdx }})" class="col-span-1 text-rose-600 font-bold">&times;</button>
                            </div>
                        @endforeach
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Notas</label>
                        <input type="text" wire:model="edit_notes" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" wire:click="$set('showEditModal', false)" class="px-3 py-2 rounded-lg border border-slate-300 font-semibold">Cancelar</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-semibold">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
