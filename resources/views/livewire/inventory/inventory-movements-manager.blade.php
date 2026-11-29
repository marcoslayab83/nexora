<div class="space-y-6">
    <div>
        <h1 class="text-xl font-bold text-slate-900">Movimientos de Inventario</h1>
        <p class="text-xs text-slate-500">Registro controlado de entradas y salidas de productos y materia prima por merma, consumo interno, cortesías, cuadres o devoluciones</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="text-sm font-bold text-slate-900 mb-4">Registrar Entrada o Salida</h2>
        <form wire:submit="registerMovement" class="space-y-4 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Tipo de Artículo</label>
                    <select wire:model.live="item_type" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="product">Producto (Terminado / Reventa)</option>
                        <option value="raw_material">Materia Prima / Insumo</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Artículo</label>
                    <select wire:model.live="item_id" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @if($item_type === 'product')
                            @foreach($products as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} (Stock: {{ (float)$p->stock_qty }})</option>
                            @endforeach
                        @else
                            @foreach($rawMaterials as $rm)
                                <option value="{{ $rm->id }}">{{ $rm->name }} (Stock: {{ (float)$rm->stock_qty }} {{ $rm->baseUnit?->symbol }})</option>
                            @endforeach
                        @endif
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Operación</label>
                    <select wire:model.live="direction" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="out">Salida (- Descontar stock)</option>
                        <option value="in">Entrada (+ Sumar stock)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Causa / Motivo</label>
                    <select wire:model="reason_category" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        @foreach($reasonCategories as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Cantidad {{ $item_type === 'raw_material' && $selectedItem?->baseUnit ? '('.$selectedItem->baseUnit->symbol.')' : '(unidades)' }}
                    </label>
                    <input type="number" step="0.01" min="0.01" wire:model.live="qty" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                    @error('qty') <span class="text-rose-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Costo Unit. Ref. (USD)</label>
                    <input type="number" step="0.0001" min="0" wire:model="unit_cost_usd" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-700 mb-1">Observación / Detalle obligatorio</label>
                    <input type="text" wire:model="notes" placeholder="Ej: 4 pasteles vencidos de vitrina / Cortesía cliente..." class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                    @error('notes') <span class="text-rose-600">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                <div class="text-slate-600">
                    @if($selectedItem)
                        Stock actual: <strong>{{ (float)$selectedItem->stock_qty }}</strong>
                        → Stock resultante estimado:
                        <strong class="{{ $direction === 'out' ? 'text-amber-700' : 'text-emerald-700' }}">
                            {{ (float)$selectedItem->stock_qty + ($direction === 'in' ? (float)$qty : -(float)$qty) }}
                        </strong>
                    @endif
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-lg {{ $direction === 'out' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-emerald-600 hover:bg-emerald-700' }} text-white font-semibold shadow-sm">
                    {{ $direction === 'out' ? 'Registrar Salida de Inventario' : 'Registrar Entrada de Inventario' }}
                </button>
            </div>
        </form>
    </div>

    {{-- Movements History --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <div class="px-4 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="font-bold text-sm text-slate-900">Historial de Movimientos (Kardex General)</span>
            <div class="flex flex-wrap gap-2">
                <input type="text" wire:model.live="search" placeholder="Buscar nota o tipo..." class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                <select wire:model.live="filterType" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                    <option value="all">Productos e Insumos</option>
                    <option value="product">Solo Productos</option>
                    <option value="raw_material">Solo Materia Prima</option>
                </select>
                <select wire:model.live="filterDirection" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                    <option value="all">Entradas y Salidas</option>
                    <option value="in">Solo Entradas (+)</option>
                    <option value="out">Solo Salidas (-)</option>
                </select>
                <select wire:model.live="filterReason" class="rounded-lg border border-slate-300 px-2.5 py-1.5">
                    <option value="all">Todas las causas</option>
                    @foreach($reasonCategories as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-3 py-2">Fecha</th>
                    <th class="px-3 py-2">Artículo</th>
                    <th class="px-3 py-2">Tipo / Causa</th>
                    <th class="px-3 py-2">Variación</th>
                    <th class="px-3 py-2">Antes → Después</th>
                    <th class="px-3 py-2">Usuario</th>
                    <th class="px-3 py-2">Detalle</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($movements as $m)
                    <tr>
                        <td class="px-3 py-2 text-slate-500 whitespace-nowrap">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-3 py-2 font-semibold text-slate-800">
                            {{ $m->item_name }}
                            <span class="text-[10px] text-slate-400">({{ $m->inventoriable_type === 'product' ? 'Producto' : 'Insumo' }})</span>
                        </td>
                        <td class="px-3 py-2">
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold text-[10px]">
                                {{ $m->reason_category ? ($reasonCategories[$m->reason_category] ?? $m->reason_category) : $m->movement_type }}
                            </span>
                        </td>
                        <td class="px-3 py-2 font-bold {{ (float)$m->qty_delta >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                            {{ (float)$m->qty_delta >= 0 ? '+' : '' }}{{ (float)$m->qty_delta }}
                        </td>
                        <td class="px-3 py-2 text-slate-600">{{ (float)$m->stock_before }} → <strong>{{ (float)$m->stock_after }}</strong></td>
                        <td class="px-3 py-2 text-slate-500">{{ $m->user?->name ?? 'Sistema' }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ $m->notes }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Sin movimientos registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
