<?php

namespace App\Services;

use App\Models\InstrumentLog;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\LabResult;
use App\Events\DataReceived;

class InstrumentParseService
{
    
    public static function handleIncomingData($raw)
    {
        // Bersihkan karakter kontrol (seperti STX/ETX) sebelum cek header
        $cleanRaw = preg_replace('/[\x00-\x1F]/', '', $raw);
        $fields = explode('|', explode("\n", $cleanRaw)[0]); // Ambil baris MSH saja
        
        $sendingApp = $fields[2] ?? ''; // Berisi "BC-6800"
        $sendingFac = $fields[3] ?? ''; // Berisi "Human"

        // Penentuan Parser berdasarkan identitas di MSH
        if ($sendingApp === 'BC-6800' || $sendingFac === 'Human') {
            // Ini adalah HumaCount 5D
            $data = self::parseHumaCount5D($raw);
            $alat = 'HumaCount5D';
        // } elseif ($sendingApp === 'HumaStar_300') {
        //     // Ini contoh jika ada alat lain
        //     $data = self::parseHumaStar($raw);
        //     $alat = 'HumaStar300';
        }
        
        // Setelah tahu alatnya apa dan datanya sudah rapi di $data
        // Simpan ke database agar Livewire bisa ambil
    }


    public static function parseHumaCount5D($raw)
    {
        if (empty($raw)) {
            return;
        }
        $raw = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $raw);
        $lines = explode("\n", trim($raw));

        // Daftar kata kunci yang jika ada di nama parameter, akan di-SKIP
        $skipKeywords = ['Mode', 'Ref Group', 'Age', 'Histogram', 'Scattergram', 'Line', 'Left Shift', 'Remark'];

        $data = [
            'instrument' => 'HumaCount5D',
            'patient' => [],
            'results' => [],
            'sample_id' => null,
        ];

        foreach ($lines as $line) {
            $fields = explode('|', trim($line));
            $segment = $fields[0] ?? '';

            // 1. Ambil Identitas Pasien
            if ($segment === 'PID') {
                $rawDate = $fields[7] ?? null; // Contoh: 19920515
                $formattedDate = null;

                if ($rawDate && strlen($rawDate) >= 8) {
                    try {
                        // Mengambil 8 karakter pertama untuk menghindari jam jika ada (YYYYMMDDHHMM)
                        $dateString = substr($rawDate, 0, 8);
                        $formattedDate = Carbon::createFromFormat('Ymd', $dateString)->format('Y-m-d');
                    } catch (\Exception $e) {
                        $formattedDate = null; // Jika format ngaco, biarkan null
                    }
                }
                $data['patient'] = [
                    'id' => $fields[3] ?? 'N/A',
                    'name' => str_replace('^', ' ', ltrim($fields[5] ?? 'Unknown', '^')),
                    'birth_date' => $formattedDate,
                    'gender' => $fields[8] ?? 'N/A',
                ];
            }

            // Ambil ID Sampel dari OBR
            if ($segment === 'OBR') {
                $data['sample_id'] = $fields[3] ?? ($fields[2] ?? 'N/A');
            }

            // 2. Ambil Hasil Lab
            // Di dalam perulangan OBX pada method parseData()
            if ($segment === 'OBX') {
                if (($fields[2] ?? '') === 'ED') {
                    continue;
                }

                $testIdentifier = $fields[3] ?? '';
                $testSubFields = explode('^', $testIdentifier);
                $testName = $testSubFields[1] ?? ($testSubFields[0] ?? 'Unknown');

                // Filter Keyword tetap sama seperti sebelumnya
                $shouldSkip = false;
                foreach ($skipKeywords as $keyword) {
                    if (str_contains($testName, $keyword)) {
                        $shouldSkip = true;
                        break;
                    }
                }

                if ($shouldSkip) {
                    continue;
                }

                $data['results'][] = [
                    'parameter' => $testName,
                    'value' => $fields[5] ?? '0',
                    'unit' => $fields[6] ?? '',
                    // 'range' kita hapus dari sini
                    'flag' => trim($fields[8] ?? ''),
                ];
            }
        }

        $newLogId = DB::transaction(function () use ($data, $raw) {
            // 1. Simpan Log
            $log = InstrumentLog::create([
                'instrument_name' => $data['instrument'],
                'raw_payload' => $raw,
                'sample_id' => $data['sample_id'] ?? 'N/A',
                'patient_name' => $data['patient']['name'] ?? null,
                'patient_id' => $data['patient']['id'] ?? null,
                'patient_dob' => $data['patient']['birth_date'] ?? null,
                'patient_gender' => $data['patient']['gender'] ?? null,
                'json_result'     => json_encode($data),
            ]);

            // 2. Simpan Results
            foreach ($data['results'] as $res) {
                LabResult::create([
                    'instrument_log_id' => $log->id,
                    'parameter' => $res['parameter'],
                    'value' => (float) $res['value'],
                    'unit' => $res['unit'],
                    // 'reference_range' => $res['range'],
                    'flag' => $res['flag'],
                ]);
            }
            return $log->id;
        });

        // Broadcast dilakukan SETELAH transaksi sukses/commit

        return $data;
    }

}