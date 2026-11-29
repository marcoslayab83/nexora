<?php

use App\Models\BusinessAgentSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        BusinessAgentSetting::query()
            ->whereNotNull('extensive_business_context')
            ->get()
            ->each(function (BusinessAgentSetting $setting): void {
                $old = '- Combo Trío Pastelero (3 pasteles a elegir + 1 bebida fría).';
                $new = '- Combo Supremo (3 pasteles sabores a elegir).';
                if (str_contains((string) $setting->extensive_business_context, $old)) {
                    $setting->update([
                        'extensive_business_context' => str_replace($old, $new, (string) $setting->extensive_business_context),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Non-destructive content update
    }
};
