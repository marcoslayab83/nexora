<?php

namespace App\Services;

use App\Models\BusinessAgentSetting;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PurchaseInvoiceParserService
{
    public function csvTemplate(): string
    {
        $lines = [
            'tipo;nombre;sku;unidad;cantidad;costo_unitario;precio_venta_usd',
            'raw_material;Harina Panadera Especial;MP-HARINA-ESP;kg;25;1.45;',
            'product;Malta Polar 250ml;BEB-MALTA250;und;24;0.55;1.00',
        ];

        return "\xEF\xBB\xBF".implode("\r\n", $lines)."\r\n";
    }

    /**
     * Parses CSV or pasted tabular rows into normalized purchase line items with catalog matching.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseCsvRows(string $rawContent): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', trim($rawContent)) ?? trim($rawContent);
        if ($clean === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $clean) ?: [];
        $parsed = [];

        foreach ($lines as $idx => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $delimiter = str_contains($line, ';') ? ';' : (str_contains($line, "\t") ? "\t" : ',');
            $cols = array_map('trim', str_getcsv($line, $delimiter));

            if ($idx === 0 && isset($cols[0]) && in_array(Str::lower($cols[0]), ['tipo', 'type', 'articulo_tipo'], true)) {
                continue;
            }

            $rawType = Str::lower((string) ($cols[0] ?? 'raw_material'));
            $type = in_array($rawType, ['product', 'producto', 'reventa', 'resale'], true) ? 'product' : 'raw_material';

            $name = trim((string) ($cols[1] ?? ''));
            if ($name === '') {
                continue;
            }

            $sku = trim((string) ($cols[2] ?? ''));
            $unitSymbol = trim((string) ($cols[3] ?? 'und'));
            $qty = $this->parseNumeric($cols[4] ?? '1', 1.0);
            $cost = $this->parseNumeric($cols[5] ?? '0', 0.0);
            $salePrice = isset($cols[6]) && trim((string) $cols[6]) !== '' ? $this->parseNumeric($cols[6], 0.0) : null;

            $parsed[] = $this->matchCatalogRow([
                'purchasable_type' => $type,
                'name' => $name,
                'sku' => $sku,
                'unit_symbol' => $unitSymbol,
                'qty_purchased' => max(0.01, $qty),
                'unit_cost_original' => max(0.0, $cost),
                'sale_price_usd' => $salePrice,
            ]);
        }

        return $parsed;
    }

    /**
     * Uses the configured LLM vision provider (OpenAI / Gemini / OpenAI-compatible) to extract invoice items.
     *
     * @return array{ok: bool, error?: string, supplier_id?: int|null, supplier_name?: string, invoice_number?: string, currency?: string, items?: array<int, array<string, mixed>>}
     */
    public function parseInvoiceWithAi(string $base64Content, string $mimeType, string $currencyHint = 'USD'): array
    {
        $settings = BusinessAgentSetting::activeDefault();
        $apiKey = trim((string) (
            $settings?->llm_api_key
            ?: config('services.nexora_llm.api_key')
            ?: config('services.nexora_llm.openai_api_key')
            ?: config('services.nexora_llm.gemini_api_key')
            ?: ''
        ));
        $provider = $settings?->llm_provider ?: (config('services.nexora_llm.gemini_api_key') ? 'gemini' : 'openai');

        if ($apiKey === '') {
            return [
                'ok' => false,
                'error' => 'No hay API Key de IA configurada en Agente IA / .env. Usa la carga por CSV o tabla rápida.',
            ];
        }

        if ($provider !== 'gemini' && str_contains(Str::lower($mimeType), 'pdf')) {
            return [
                'ok' => false,
                'error' => 'El proveedor OpenAI configurado no procesa PDF directo por visión. Sube una imagen (JPG/PNG) o configura Gemini en Agente IA.',
            ];
        }

        $prompt = <<<PROMPT
Eres un extractor contable de facturas de proveedores para un sistema ERP llamado Nexora.
Analiza la imagen o documento de factura adjunto y devuelve ÚNICAMENTE un JSON válido (sin markdown) con esta estructura exacta:
{
  "supplier_name": "Nombre del proveedor si aparece o cadena vacía",
  "invoice_number": "Número de factura o nota si aparece o cadena vacía",
  "currency": "USD o VES según la moneda predominante (si no es clara usa {$currencyHint})",
  "items": [
    {
      "name": "Nombre limpio del producto o insumo",
      "sku": "Código/SKU si aparece o cadena vacía",
      "suggested_type": "raw_material o product (usa raw_material para ingredientes/insumos y product para bebidas/artículos de reventa)",
      "unit_symbol": "kg, g, L, ml o und",
      "qty": 1,
      "unit_cost": 0.00
    }
  ]
}
PROMPT;

        try {
            $decoded = $provider === 'gemini'
                ? $this->callGeminiVision($settings, $apiKey, $prompt, $base64Content, $mimeType)
                : $this->callOpenAiVision($settings, $apiKey, $prompt, $base64Content, $mimeType);

            if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
                return [
                    'ok' => false,
                    'error' => 'La IA no pudo extraer ítems estructurados de esta factura. Verifica la nitidez de la imagen.',
                ];
            }

            $supplierName = trim((string) ($decoded['supplier_name'] ?? ''));
            $matchedSupplier = $supplierName !== ''
                ? Supplier::query()->where('name', 'like', "%{$supplierName}%")->first()
                : null;

            $currency = strtoupper(trim((string) ($decoded['currency'] ?? $currencyHint)));
            if (! in_array($currency, ['USD', 'VES'], true)) {
                $currency = $currencyHint;
            }

            $mappedItems = [];
            foreach ($decoded['items'] as $rawItem) {
                if (! is_array($rawItem)) {
                    continue;
                }
                $name = trim((string) ($rawItem['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $type = ($rawItem['suggested_type'] ?? 'raw_material') === 'product' ? 'product' : 'raw_material';

                $mappedItems[] = $this->matchCatalogRow([
                    'purchasable_type' => $type,
                    'name' => $name,
                    'sku' => trim((string) ($rawItem['sku'] ?? '')),
                    'unit_symbol' => trim((string) ($rawItem['unit_symbol'] ?? 'und')),
                    'qty_purchased' => max(0.01, (float) ($rawItem['qty'] ?? 1)),
                    'unit_cost_original' => max(0.0, (float) ($rawItem['unit_cost'] ?? 0)),
                    'sale_price_usd' => null,
                ]);
            }

            return [
                'ok' => true,
                'supplier_id' => $matchedSupplier?->id,
                'supplier_name' => $supplierName,
                'invoice_number' => trim((string) ($decoded['invoice_number'] ?? '')),
                'currency' => $currency,
                'items' => $mappedItems,
            ];
        } catch (\Throwable $e) {
            Log::warning('[NEXORA][OCR] Error procesando factura con IA: '.$e->getMessage());

            return [
                'ok' => false,
                'error' => 'Error al consultar la IA: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function matchCatalogRow(array $row): array
    {
        $type = $row['purchasable_type'];
        $name = $row['name'];
        $sku = $row['sku'];

        $unit = $this->resolveUnit($row['unit_symbol']);
        $matchedId = null;

        if ($type === 'raw_material') {
            $rm = RawMaterial::query()
                ->when($sku !== '', fn ($q) => $q->where('sku', $sku))
                ->orWhereRaw('LOWER(name) = ?', [Str::lower($name)])
                ->first()
                ?? RawMaterial::query()->where('name', 'like', "%{$name}%")->first();

            if ($rm) {
                $matchedId = $rm->id;
                if ($row['unit_symbol'] === '') {
                    $unit = Unit::query()->find($rm->default_purchase_unit_id) ?? $unit;
                }
            }
        } else {
            $prod = Product::query()
                ->where('type', 'resale')
                ->where(function ($q) use ($sku, $name): void {
                    if ($sku !== '') {
                        $q->where('sku', $sku)->orWhereRaw('LOWER(name) = ?', [Str::lower($name)]);
                    } else {
                        $q->whereRaw('LOWER(name) = ?', [Str::lower($name)]);
                    }
                })
                ->first()
                ?? Product::query()->where('type', 'resale')->where('name', 'like', "%{$name}%")->first();

            if ($prod) {
                $matchedId = $prod->id;
            }
        }

        $isNew = $matchedId === null;
        $salePrice = $row['sale_price_usd'];
        if ($type === 'product' && $isNew && ($salePrice === null || $salePrice <= 0)) {
            $salePrice = round(max(0.01, (float) $row['unit_cost_original']) * 1.4, 2);
        }

        return [
            'purchasable_type' => $type,
            'purchasable_id' => $matchedId ?? '',
            'create_new' => $isNew,
            'new_name' => $name,
            'new_sku' => $sku,
            'new_sale_price_usd' => $salePrice !== null ? (string) $salePrice : '',
            'unit_id' => $unit?->id ?? Unit::query()->value('id'),
            'qty_purchased' => (string) $row['qty_purchased'],
            'unit_cost_original' => (string) $row['unit_cost_original'],
        ];
    }

    protected function resolveUnit(string $symbolOrName): ?Unit
    {
        $clean = Str::lower(trim($symbolOrName));
        $aliases = [
            'kilo' => 'kg',
            'kilos' => 'kg',
            'kilogramo' => 'kg',
            'kilogramos' => 'kg',
            'gramo' => 'g',
            'gramos' => 'g',
            'gr' => 'g',
            'litro' => 'l',
            'litros' => 'l',
            'lt' => 'l',
            'unidad' => 'und',
            'unidades' => 'und',
            'pza' => 'und',
            'pieza' => 'und',
            'u' => 'und',
        ];
        $target = $aliases[$clean] ?? $clean;

        return Unit::query()
            ->whereRaw('LOWER(symbol) = ?', [$target])
            ->orWhereRaw('LOWER(name) = ?', [$clean])
            ->first()
            ?? Unit::query()->where('symbol', 'und')->first()
            ?? Unit::query()->first();
    }

    protected function parseNumeric(mixed $raw, float $default): float
    {
        $str = trim((string) $raw);
        if ($str === '') {
            return $default;
        }
        $normalized = str_replace(',', '.', preg_replace('/[^0-9.,-]/', '', $str) ?? '');

        return is_numeric($normalized) ? (float) $normalized : $default;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function callOpenAiVision(
        ?BusinessAgentSetting $settings,
        string $apiKey,
        string $prompt,
        string $base64,
        string $mimeType
    ): ?array {
        $baseUrl = rtrim(trim((string) ($settings?->llm_base_url ?: 'https://api.openai.com/v1')), '/');
        $model = trim((string) ($settings?->llm_model ?: 'gpt-4o-mini'));

        $response = Http::connectTimeout(10)
            ->timeout(45)
            ->withHeaders(['Expect' => ''])
            ->withOptions(['force_ip_resolve' => 'v4', 'version' => '1.1'])
            ->withToken($apiKey)
            ->post("{$baseUrl}/chat/completions", [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            ['type' => 'image_url', 'image_url' => ['url' => "data:{$mimeType};base64,{$base64}"]],
                        ],
                    ],
                ],
                'temperature' => 0.1,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('HTTP '.$response->status().': '.$response->body());
        }

        return $this->decodeJson((string) ($response->json('choices.0.message.content') ?? ''));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function callGeminiVision(
        ?BusinessAgentSetting $settings,
        string $apiKey,
        string $prompt,
        string $base64,
        string $mimeType
    ): ?array {
        $model = trim((string) ($settings?->llm_model ?: 'gemini-3.8-flash'));
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $response = Http::connectTimeout(10)
            ->timeout(45)
            ->withHeaders(['Expect' => ''])
            ->withOptions(['force_ip_resolve' => 'v4', 'version' => '1.1'])
            ->post($endpoint, [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $prompt],
                        [
                            'inline_data' => [
                                'mime_type' => $mimeType,
                                'data' => $base64,
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
            ],
        ]);

        if (! $response->successful()) {
            throw new \RuntimeException('HTTP '.$response->status().': '.$response->body());
        }

        return $this->decodeJson((string) ($response->json('candidates.0.content.parts.0.text') ?? ''));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function decodeJson(string $raw): ?array
    {
        $clean = trim($raw);
        if (str_starts_with($clean, '```')) {
            $clean = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $clean) ?? $clean;
        }
        $decoded = json_decode($clean, true);

        return is_array($decoded) ? $decoded : null;
    }
}
