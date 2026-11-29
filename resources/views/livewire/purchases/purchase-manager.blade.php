<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Compras & Abastecimiento</h1>
            <p class="text-xs text-slate-500">Carga manual, importación masiva CSV o lectura OCR con IA de facturas de proveedor con creación automática de artículos</p>
        </div>
        <button wire:click="$set('showSupplierModal', true)" type="button" class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
            + Nuevo Proveedor
        </button>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h2 class="text-sm font-bold text-slate-900">Registrar Factura de Compra</h2>
            <div class="inline-flex rounded-lg bg-slate-100 p-1 text-xs font-semibold">
                <button type="button" wire:click="setEntryMode('manual')"
                    class="px-3 py-1.5 rounded-md transition {{ $entryMode === 'manual' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600' }}">
                    Tabla Rápida
                </button>
                <button type="button" wire:click="setEntryMode('csv')"
                    class="px-3 py-1.5 rounded-md transition {{ $entryMode === 'csv' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600' }}">
                    Carga Masiva CSV / Excel
                </button>
                <button type="button" wire:click="setEntryMode('ocr')"
                    class="px-3 py-1.5 rounded-md transition {{ $entryMode === 'ocr' ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-600' }}">
                    Leer Factura con IA (Foto/PDF)
                </button>
            </div>
        </div>

        {{-- Mode 2: CSV / Tabular --}}
        @if($entryMode === 'csv')
            <div class="p-4 rounded-xl bg-indigo-50/70 border border-indigo-200 space-y-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div class="font-bold text-indigo-950">Importación Masiva por CSV / Tabla</div>
                        <div class="text-[11px] text-indigo-700">Columnas: <code>tipo;nombre;sku;unidad;cantidad;costo_unitario;precio_venta_usd</code>. Los artículos no existentes se marcan como <strong>Nuevo</strong> para crearse al guardar.</div>
                    </div>
                    <button type="button" wire:click="downloadCsvTemplate" class="px-3 py-1.5 rounded-lg bg-white border border-indigo-300 text-indigo-700 font-semibold hover:bg-indigo-100">
                        Descargar Plantilla CSV
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Subir archivo (.csv o .txt)</label>
                        <input type="file" wire:model="csvFile" accept=".csv,.txt" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">O pegar líneas directo desde Excel</label>
                        <textarea wire:model="csvPaste" rows="2" placeholder="product;Agua Mineral 500ml;BEB-AGUA;und;24;0.30;0.80" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-mono"></textarea>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="button" wire:click="parseBulkCsv" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold">
                        Cargar Líneas en la Factura
                    </button>
                </div>
            </div>
        @endif

        {{-- Mode 3: AI OCR --}}
        @if($entryMode === 'ocr')
            <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200 space-y-3 text-xs">
                <div>
                    <div class="font-bold text-emerald-950">Lectura Automática de Factura con IA (OCR / Visión)</div>
                    <div class="text-[11px] text-emerald-800">Sube una foto nítida (JPG/PNG/WEBP) o PDF (con Gemini) de la factura del proveedor. La IA extraerá proveedor, número, moneda e ítems para que los revises antes de guardar.</div>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <input type="file" wire:model="invoiceFile" accept=".jpg,.jpeg,.png,.webp,.pdf" class="flex-1 min-w-[220px] rounded-lg border border-emerald-300 bg-white px-3 py-1.5">
                    <button type="button" wire:click="analyzeInvoiceWithAi" wire:loading.attr="disabled"
                        class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold disabled:opacity-50">
                        <span wire:loading.remove wire:target="analyzeInvoiceWithAi">Analizar Factura con IA</span>
                        <span wire:loading wire:target="analyzeInvoiceWithAi">Leyendo factura...</span>
                    </button>
                </div>
                @error('invoiceFile') <span class="text-rose-600 block">{{ $message }}</span> @enderror
            </div>
        @endif

        <form wire:submit="savePurchase" class="space-y-4 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Proveedor</label>
                    <select wire:model="supplier_id" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">-- Compra directa / Nuevo por nombre --</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                        @endforeach
                    </select>
                    @if(!$supplier_id)
                        <input type="text" wire:model="supplier_name_override" placeholder="Nombre proveedor detectado (opcional)" class="mt-1.5 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[11px]">
                    @endif
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nro. Factura / Nota</label>
                    <input type="text" wire:model="invoice_number" placeholder="FAC-00123" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Moneda de Factura</label>
                    <select wire:model.live="purchase_currency" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="USD">Dólares (USD)</option>
                        <option value="VES">Bolívares (VES)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Tasa BCV aplicada (Bs/$)</label>
                    <input type="number" step="0.0001" wire:model.live="exchange_rate_bs" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-slate-700">Ítems de la Compra ({{ count($items) }})</span>
                    <button type="button" wire:click="addLine" class="px-2.5 py-1 rounded-md bg-indigo-50 text-indigo-700 font-semibold hover:bg-indigo-100">
                        + Agregar Línea
                    </button>
                </div>

                @foreach($items as $idx => $item)
                    <div class="bg-slate-50 p-3 rounded-lg border {{ !empty($item['create_new']) ? 'border-amber-300 bg-amber-50/30' : 'border-slate-200' }} space-y-2">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end">
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tipo</label>
                                <select wire:model.live="items.{{ $idx }}.purchasable_type" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                                    <option value="raw_material">Materia Prima</option>
                                    <option value="product">Producto Reventa</option>
                                </select>
                            </div>
                            <div class="md:col-span-4">
                                <div class="flex items-center justify-between mb-1">
                                    <label class="text-[11px] font-semibold text-slate-600">
                                        {{ !empty($item['create_new']) ? 'Nombre del Artículo NUEVO' : 'Artículo existente' }}
                                    </label>
                                    <button type="button" wire:click="toggleNewItem({{ $idx }})" class="text-[10px] font-bold px-1.5 py-0.5 rounded {{ !empty($item['create_new']) ? 'bg-amber-200 text-amber-900' : 'bg-indigo-100 text-indigo-700' }}">
                                        {{ !empty($item['create_new']) ? 'Usar existente' : '+ Crear nuevo' }}
                                    </button>
                                </div>
                                @if(!empty($item['create_new']))
                                    <input type="text" wire:model="items.{{ $idx }}.new_name" placeholder="Nombre nuevo producto/insumo" class="w-full rounded-lg border border-amber-300 bg-white px-2.5 py-1.5">
                                @else
                                    <select wire:model.live="items.{{ $idx }}.purchasable_id" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                                        <option value="">-- Seleccionar --</option>
                                        @if(($item['purchasable_type'] ?? 'raw_material') === 'raw_material')
                                            @foreach($rawMaterials as $rm)
                                                <option value="{{ $rm->id }}">{{ $rm->name }}</option>
                                            @endforeach
                                        @else
                                            @foreach($resaleProducts as $prod)
                                                <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                @endif
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Unidad</label>
                                <select wire:model="items.{{ $idx }}.unit_id" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                                    @foreach($units as $u)
                                        <option value="{{ $u->id }}">{{ $u->symbol }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-1">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Cant.</label>
                                <input type="number" step="0.01" wire:model.live="items.{{ $idx }}.qty_purchased" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Costo Unit. ({{ $purchase_currency }})</label>
                                <input type="number" step="0.0001" wire:model.live="items.{{ $idx }}.unit_cost_original" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                            </div>
                            <div class="md:col-span-1 flex justify-end">
                                <button type="button" wire:click="removeLine({{ $idx }})" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 font-bold">&times;</button>
                            </div>
                        </div>

                        @if(!empty($item['create_new']))
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1 border-t border-amber-200/60">
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500">SKU (Opcional)</label>
                                    <input type="text" wire:model="items.{{ $idx }}.new_sku" placeholder="Ej: BEB-001" class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">
                                </div>
                                @if(($item['purchasable_type'] ?? '') === 'product')
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-500">Categoría</label>
                                        <select wire:model="items.{{ $idx }}.new_category_id" class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">
                                            @foreach($categories as $cat)
                                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-500">Precio Venta (USD)</label>
                                        <input type="number" step="0.01" wire:model="items.{{ $idx }}.new_sale_price_usd" placeholder="Auto (+40%)" class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                <input type="text" wire:model="notes" placeholder="Observaciones opcionales..." class="flex-1 min-w-[200px] rounded-lg border border-slate-300 px-3 py-2">
                <button type="submit" class="px-5 py-2.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-sm">
                    Registrar Compra y Recalcular Costos
                </button>
            </div>
        </form>
    </div>

    {{-- Recent Purchases --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <div class="px-4 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <span class="font-bold text-sm text-slate-900">Facturas de Compra Registradas</span>
            <input type="text" wire:model.live="searchPurchases" placeholder="Buscar factura o proveedor..." class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs">
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-2.5">Fecha</th>
                    <th class="px-4 py-2.5">Factura</th>
                    <th class="px-4 py-2.5">Proveedor</th>
                    <th class="px-4 py-2.5">Ítems</th>
                    <th class="px-4 py-2.5">Total Factura</th>
                    <th class="px-4 py-2.5">Equivalente</th>
                    @if(auth()->user()->isAdmin())
                        <th class="px-4 py-2.5 text-right">Admin</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($recentPurchases as $p)
                    <tr>
                        <td class="px-4 py-2.5 text-slate-500">{{ $p->purchased_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2.5 font-mono font-semibold">{{ $p->invoice_number ?? '#'.$p->id }}</td>
                        <td class="px-4 py-2.5">{{ $p->supplier?->name ?? 'Directa' }}</td>
                        <td class="px-4 py-2.5">{{ $p->items->count() }}</td>
                        <td class="px-4 py-2.5 font-semibold">{{ $p->currency }} {{ number_format((float)$p->total_original, 2) }}</td>
                        <td class="px-4 py-2.5 font-bold text-indigo-700">{{ \App\Support\CurrencyHelper::format((float)$p->total_usd, $currency, $rate) }}</td>
                        @if(auth()->user()->isAdmin())
                            <td class="px-4 py-2.5 text-right space-x-1 whitespace-nowrap">
                                <button type="button" wire:click="openEditPurchase({{ $p->id }})" class="px-2.5 py-1 rounded bg-indigo-50 text-indigo-700 hover:bg-indigo-100 font-semibold">Editar</button>
                                <button type="button" wire:click="deletePurchase({{ $p->id }})" wire:confirm="¿Eliminar esta factura de compra? Se revertirá el inventario ingresado y se recalcularán los costos." class="px-2.5 py-1 rounded bg-rose-50 text-rose-700 hover:bg-rose-100 font-semibold">Eliminar</button>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Sin compras registradas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Edit Purchase Modal (Admin) --}}
    @if($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-xl shadow-xl max-w-4xl w-full p-5 max-h-[90vh] overflow-y-auto text-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Editar Factura de Compra #{{ $editingPurchaseId }}</h3>
                    <button type="button" wire:click="$set('showEditModal', false)" class="text-lg text-slate-400">&times;</button>
                </div>

                <form wire:submit="saveEditedPurchase" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Proveedor</label>
                            <select wire:model="edit_supplier_id" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5">
                                <option value="">-- Directa --</option>
                                @foreach($suppliers as $sup)
                                    <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Nro. Factura</label>
                            <input type="text" wire:model="edit_invoice_number" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Moneda</label>
                            <select wire:model="edit_currency" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5">
                                <option value="USD">USD</option>
                                <option value="VES">VES</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Tasa BCV</label>
                            <input type="number" step="0.0001" wire:model="edit_exchange_rate_bs" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-700">Ítems</span>
                            <button type="button" wire:click="addEditLine" class="px-2.5 py-1 rounded bg-indigo-50 text-indigo-700 font-semibold">+ Línea</button>
                        </div>
                        @foreach($editItems as $eIdx => $eItem)
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end bg-slate-50 p-2.5 rounded-lg border border-slate-200">
                                <div class="md:col-span-2">
                                    <select wire:model.live="editItems.{{ $eIdx }}.purchasable_type" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                        <option value="raw_material">Materia Prima</option>
                                        <option value="product">Reventa</option>
                                    </select>
                                </div>
                                <div class="md:col-span-4">
                                    <select wire:model="editItems.{{ $eIdx }}.purchasable_id" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                        @if(($eItem['purchasable_type'] ?? 'raw_material') === 'raw_material')
                                            @foreach($rawMaterials as $rm)
                                                <option value="{{ $rm->id }}">{{ $rm->name }}</option>
                                            @endforeach
                                        @else
                                            @foreach($resaleProducts as $prod)
                                                <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                                <div class="md:col-span-2">
                                    <select wire:model="editItems.{{ $eIdx }}.unit_id" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                        @foreach($units as $u)
                                            <option value="{{ $u->id }}">{{ $u->symbol }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="md:col-span-1">
                                    <input type="number" step="0.01" wire:model="editItems.{{ $eIdx }}.qty_purchased" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                </div>
                                <div class="md:col-span-2">
                                    <input type="number" step="0.0001" wire:model="editItems.{{ $eIdx }}.unit_cost_original" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                </div>
                                <div class="md:col-span-1 flex justify-end">
                                    <button type="button" wire:click="removeEditLine({{ $eIdx }})" class="px-2 py-1 rounded bg-rose-50 text-rose-600 font-bold">&times;</button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <input type="text" wire:model="edit_notes" placeholder="Observaciones..." class="w-full rounded-lg border border-slate-300 px-3 py-2">

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" wire:click="$set('showEditModal', false)" class="px-3 py-2 rounded-lg border border-slate-300 font-semibold">Cancelar</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-semibold">Guardar Cambios y Recalcular</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if($showSupplierModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="bg-white rounded-xl shadow-xl max-w-md w-full p-5 text-xs">
                <h3 class="text-base font-bold text-slate-900">Nuevo Proveedor</h3>
                <form wire:submit="saveSupplier" class="mt-4 space-y-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Razón Social / Nombre</label>
                        <input type="text" wire:model="supName" class="w-full rounded-lg border border-slate-300 px-3 py-2" required>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">RIF / Cédula</label>
                            <input type="text" wire:model="supTaxId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Teléfono</label>
                            <input type="text" wire:model="supPhone" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showSupplierModal', false)" class="px-3 py-2 rounded-lg border border-slate-300 font-semibold">Cancelar</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-semibold">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
