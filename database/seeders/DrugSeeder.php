<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DrugSeeder extends Seeder
{
    /**
     * Canonical master drug catalog.
     *
     * @var array<int, array{name: string, code: string, cut_off: int}>
     */
    public const MASTER_DRUGS = [
        ['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000],
        ['name' => 'Methamphetamine', 'code' => 'MTH', 'cut_off' => 1000],
        ['name' => 'Barbiturate', 'code' => 'BAR', 'cut_off' => 300],
        ['name' => 'Buprenorphine', 'code' => 'BUP', 'cut_off' => 5],
        ['name' => 'Benzodiazepine', 'code' => 'BZO', 'cut_off' => 300],
        ['name' => 'Cocaine', 'code' => 'COC', 'cut_off' => 300],
        ['name' => 'AB PINACA', 'code' => 'K3', 'cut_off' => 10],
        ['name' => 'Ketamine', 'code' => 'KET', 'cut_off' => 100],
        ['name' => 'Methadone', 'code' => 'MTD', 'cut_off' => 300],
        ['name' => 'Opiate', 'code' => 'OPI', 'cut_off' => 300],
        ['name' => 'Pregabalin', 'code' => 'PGB', 'cut_off' => 500],
        ['name' => 'Cannabinoid', 'code' => 'THC', 'cut_off' => 50],
        ['name' => 'Tramadol', 'code' => 'TRA', 'cut_off' => 300],
        ['name' => 'Phencyclidine', 'code' => 'PCP', 'cut_off' => 25],
        ['name' => 'Methylenedioxymethamphetamine', 'code' => 'MDMA', 'cut_off' => 500],
        ['name' => 'Synthetic Cannabinoids (Spice)', 'code' => 'K2', 'cut_off' => 25],
    ];

    /**
     * Idempotently populate all canonical master drug records.
     *
     * @return array{inserted: int, updated: int, unchanged: int, total: int}
     */
    public static function seedMasterDrugs(): array
    {
        return DB::transaction(function (): array {
            $now = now();
            $inserted = 0;
            $updated = 0;
            $unchanged = 0;

            foreach (self::MASTER_DRUGS as $drug) {
                $existing = DB::table('drugs')
                    ->where('code', $drug['code'])
                    ->first();

                if ($existing === null) {
                    $existing = DB::table('drugs')
                        ->whereRaw('UPPER(code) = ?', [strtoupper($drug['code'])])
                        ->first();
                }

                if ($existing === null) {
                    DB::table('drugs')->insert([
                        'name' => $drug['name'],
                        'code' => $drug['code'],
                        'cut_off' => $drug['cut_off'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $inserted++;
                    continue;
                }

                if (
                    $existing->name !== $drug['name']
                    || $existing->code !== $drug['code']
                    || (int) $existing->cut_off !== $drug['cut_off']
                ) {
                    DB::table('drugs')
                        ->where('id', $existing->id)
                        ->update([
                            'name' => $drug['name'],
                            'code' => $drug['code'],
                            'cut_off' => $drug['cut_off'],
                            'updated_at' => $now,
                        ]);
                    $updated++;
                    continue;
                }

                $unchanged++;
            }

            return [
                'inserted' => $inserted,
                'updated' => $updated,
                'unchanged' => $unchanged,
                'total' => count(self::MASTER_DRUGS),
            ];
        });
    }

    public function run(): void
    {
        $stats = self::seedMasterDrugs();

        if ($this->command) {
            $this->command->info(sprintf(
                'Drugs master data seeded: %d inserted, %d updated, %d unchanged (%d total).',
                $stats['inserted'],
                $stats['updated'],
                $stats['unchanged'],
                $stats['total']
            ));
        }
    }
}
