<?php

namespace App\Console\Commands;

use App\Models\Hospital;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportHospitalsCommand extends Command
{
    protected $signature = 'jagara:import-hospitals
                            {--path= : Path CSV (default database/data/rumah_sakit.csv)}
                            {--fresh : Hapus data hospitals lalu import ulang}';

    protected $description = 'Import data rumah sakit (CSV Kemenkes/SIRS) ke tabel hospitals';

    public function handle(): int
    {
        $path = $this->option('path') ?: database_path('data/rumah_sakit.csv');

        if (! is_readable($path)) {
            $this->error("CSV tidak ditemukan / tidak bisa dibaca: {$path}");

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            Hospital::query()->delete();
            $this->warn('Tabel hospitals dikosongkan.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $this->error('Gagal membuka CSV.');

            return self::FAILURE;
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            $this->error('CSV kosong.');

            return self::FAILURE;
        }

        $header = array_map(static fn ($h) => trim((string) $h, " \t\n\r\0\x0B\""), $header);
        $index = array_flip($header);

        foreach (['nama', 'lokasi.lat', 'lokasi.lon'] as $required) {
            if (! isset($index[$required])) {
                fclose($handle);
                $this->error("Kolom wajib hilang: {$required}");

                return self::FAILURE;
            }
        }

        $upserted = 0;
        $skipped = 0;
        $batch = [];

        while (($row = fgetcsv($handle)) !== false) {
            $get = static function (string $key) use ($row, $index): ?string {
                if (! isset($index[$key])) {
                    return null;
                }
                $value = $row[$index[$key]] ?? null;
                if ($value === null) {
                    return null;
                }
                $value = trim((string) $value);
                if ($value === '' || strtoupper($value) === 'NA') {
                    return null;
                }

                return $value;
            };

            $lat = $get('lokasi.lat');
            $lon = $get('lokasi.lon');
            $name = $get('nama');

            if ($name === null || $lat === null || $lon === null
                || ! is_numeric($lat) || ! is_numeric($lon)) {
                $skipped++;

                continue;
            }

            $latF = (float) $lat;
            $lonF = (float) $lon;
            // 0,0 hampir pasti data rusak di export SIRS.
            if (($latF == 0.0 && $lonF == 0.0)
                || $latF < -90 || $latF > 90
                || $lonF < -180 || $lonF > 180) {
                $skipped++;

                continue;
            }

            $kode = $get('kode_rs');
            if ($kode === '0') {
                $kode = null;
            }

            $batch[] = [
                'kode_rs' => $kode,
                'name' => $name,
                'phone' => $get('telepon'),
                'address' => $get('alamat'),
                'region' => $get('wilayah'),
                'facility_class' => $get('tipe'),
                'bed_count' => max(0, (int) ($get('tempat_tidur') ?? 0)),
                'latitude' => round($latF, 7),
                'longitude' => round($lonF, 7),
                'coords_source' => 'csv',
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ];

            if (count($batch) >= 200) {
                $upserted += $this->flushBatch($batch);
                $batch = [];
            }
        }

        fclose($handle);

        if ($batch !== []) {
            $upserted += $this->flushBatch($batch);
        }

        $this->info("Import selesai. Upsert: {$upserted}, dilewati: {$skipped}.");
        $this->info('Total aktif: '.Hospital::query()->where('is_active', true)->count());

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    private function flushBatch(array $batch): int
    {
        // Upsert by kode_rs when present; rows without kode get insert-only via unique skip.
        $withKode = [];
        $withoutKode = [];

        foreach ($batch as $row) {
            if (! empty($row['kode_rs'])) {
                $withKode[] = $row;
            } else {
                $withoutKode[] = $row;
            }
        }

        $count = 0;

        if ($withKode !== []) {
            // CSV punya beberapa kode_rs duplikat — last-wins per batch.
            $deduped = [];
            foreach ($withKode as $row) {
                $deduped[(string) $row['kode_rs']] = $row;
            }
            $withKode = array_values($deduped);

            Hospital::upsert(
                $withKode,
                ['kode_rs'],
                [
                    'name',
                    'phone',
                    'address',
                    'region',
                    'facility_class',
                    'bed_count',
                    'latitude',
                    'longitude',
                    'is_active',
                    'updated_at',
                ]
            );
            $count += count($withKode);
        }

        if ($withoutKode !== []) {
            DB::table('hospitals')->insert($withoutKode);
            $count += count($withoutKode);
        }

        return $count;
    }
}
