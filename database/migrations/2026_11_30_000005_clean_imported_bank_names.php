<?php

use App\Support\Banking\InstitutionLogos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Imported wallets typed as "Revolut Ltd." become "Revolut", like the user's other
 * imported Revolut wallets.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('bank_connections')
            ->where('provider', 'import')
            ->whereNotNull('institution_name')
            ->orderBy('id')
            ->get(['id', 'institution_name', 'aspsp_name'])
            ->each(function (object $connection): void {
                $clean = InstitutionLogos::cleanName($connection->institution_name);

                if ($clean !== '' && $clean !== $connection->institution_name) {
                    DB::table('bank_connections')->where('id', $connection->id)->update([
                        'institution_name' => $clean,
                        'aspsp_name' => $connection->aspsp_name === $connection->institution_name ? $clean : $connection->aspsp_name,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Names are not restored.
    }
};
