<?php

use Livewire\Component;
use Livewire\Attributes\On;
use App\Models\InstrumentLog;
use App\Models\LabResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Transaction;
use Carbon\Carbon;
use App\Services\InstrumentParseService;

new class extends Component {
    public $rawContent = '';
    public $jsonResult = '';
    public $savedResults = [];
    public $patientResult;
    public $currentId;

    public function parseData()
    {
        if (empty($this->rawContent)) {
            return;
        }

        $lines = explode("\n", trim($this->rawContent));

        // Daftar kata kunci yang jika ada di nama parameter, akan di-SKIP
        $skipKeywords = ['Mode', 'Ref Group', 'Age', 'Histogram', 'Scattergram', 'Line', 'Left Shift', 'Remark'];

        $data = [
            'patient' => [],
            'results' => [],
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

        // $data = InstrumentParseService::parseHumaCount5D($this->rawContent);

        // $this->jsonResult = json_encode($data, JSON_PRETTY_PRINT);
        $this->storeToDatabase($data);
    }

    public function storeToDatabase($parsedData)
    {
        DB::transaction(function () use ($parsedData) {
            // 1. Simpan Log
            $log = InstrumentLog::create([
                'instrument_name' => 'HumaCount5D',
                'raw_payload' => $this->rawContent,
                'sample_id' => $parsedData['sample_id'] ?? '5',
                'patient_name' => $parsedData['patient']['name'] ?? null,
                'patient_id' => $parsedData['patient']['id'] ?? null,
                'patient_dob' => $parsedData['patient']['birth_date'] ?? null,
                'patient_gender' => $parsedData['patient']['gender'] ?? null,
                'json_result' => json_encode($parsedData),
            ]);

            // 2. Simpan Results
            foreach ($parsedData['results'] as $res) {
                LabResult::create([
                    'instrument_log_id' => $log->id,
                    'parameter' => $res['parameter'],
                    'value' => (float) $res['value'],
                    'unit' => $res['unit'],
                    // 'reference_range' => $res['range'],
                    'flag' => $res['flag'],
                ]);
            }

            // 3. Ambil kembali dari DB untuk ditampilkan di Preview
            $this->savedResults = LabResult::where('instrument_log_id', $log->id)->get();
            $this->patientResult = InstrumentLog::find($log->id);
        });

        $this->rawContent = ''; // Kosongkan input setelah berhasil
        ToastMagic::success('Data berhasil disimpan ke database!');
    }

    public function render()
    {
        $this->patientResult = InstrumentLog::latest()->first();
        $this->jsonResult = json_encode(json_decode($this->patientResult->json_result), JSON_PRETTY_PRINT);

        if ($this->patientResult) {
            $this->savedResults = LabResult::where('instrument_log_id', $this->patientResult->id)->get();
        }
        return $this->view([
            'savedResults' => $this->savedResults,
            'patientResult' => $this->patientResult,
            'jsonResult' => $this->jsonResult,
        ]);
    }
};
?>

<div class="max-w-full mx-auto p-6">
    <div class="max-w-full mx-auto p-6 bg-white border rounded-lg" x-data="{
        copyStatus: 'Copy',
        copyToClipboard() {
            const textArea = document.getElementById('sampleRawData');
    
            // Coba pakai cara modern dulu
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(textArea.value).then(() => {
                    this.updateStatus();
                });
            } else {
                // Fallback: Cara lama untuk HTTP / Non-Secure
                textArea.select();
                try {
                    document.execCommand('copy');
                    this.updateStatus();
                } catch (err) {
                    alert('Gagal menyalin teks secara otomatis.');
                }
                // Hilangkan seleksi agar tidak mengganggu pandangan
                window.getSelection().removeAllRanges();
            }
        },
        updateStatus() {
            this.copyStatus = 'Copied!';
            setTimeout(() => this.copyStatus = 'Copy', 2000);
        }
    }">
        <div class="mb-6 border-b pb-4">
            <h2 class="text-2xl font-bold text-gray-800">LIS Debugger & Parser HumaCount 5D</h2>
            <p class="text-sm text-gray-500">Gunakan contoh data di bawah untuk simulasi alat HUMAN HumaCount 5D</p>
        </div>

        <div class="mb-8 relative group">
            <div class="flex justify-between items-center mb-2">
                <span class="text-xs font-semibold text-indigo-600 bg-indigo-50 px-2 py-1 rounded">Contoh Message Alat
                    (HUMAN)</span>
                <button @click="copyToClipboard()"
                    class="flex items-center gap-1 text-xs font-medium text-gray-500 hover:text-indigo-600 transition">
                    <svg x-show="copyStatus === 'Copy'" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4"
                        fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                    </svg>
                    <svg x-show="copyStatus === 'Copied!'" xmlns="http://www.w3.org/2000/svg"
                        class="h-4 w-4 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span x-text="copyStatus"></span>
                </button>
            </div>

            <textarea id="sampleRawData" readonly
                class="w-full h-32 p-3 font-mono text-[10px] bg-gray-50 border border-dashed border-gray-300 rounded-md text-gray-400 focus:outline-none">
MSH|^~\&|BC-
6800|Human|||20140927131905||ORU^R01|2849dc32654641d2b5c8ae229cf4f061|P|2.3.1||||||UNICODE
PID|1||05012006^^^^MR||^Miller Andrew||19991001000000|Male
PV1|1|Inpatient|Internal medicine^1^2|||||||||||||||||Self-paid
OBR|1||5|00001^Automated Count^99MRC||20140918091000|20140918105930|||Dr.
Wang||||20140918103000||||||||||HM||||||||develop
OBX|1|IS|08001^Loading Mode^99MRC||O||||||F
OBX|2|IS|08002^Blood Mode^99MRC||W||||||F
OBX|3|IS|08003^Test Mode^99MRC||CBC+DIFF||||||F
OBX|4|NM|30525-0^Age^LN||15|yr|||||F
OBX|5|IS|01001^Remark^99MRC||||||||F
OBX|6|IS|01002^Ref Group^99MRC||Adult male||||||F
OBX|7|NM|6690-2^WBC^LN||15.51|10*9/L|4.00-10.00|H|||F
OBX|8|NM|770-8^NEU%^LN||66.1|%|50.0-70.0||||F
OBX|9|NM|736-9^LYM%^LN||28.1|%|20.0-40.0||||F
OBX|10|NM|5905-5^MON%^LN||4.4|%|3.0-12.0||||F
OBX|11|NM|713-8^EOS%^LN||1.2|%|0.5-5.0||||F
OBX|12|NM|706-2^BAS%^LN||0.2|%|0.0-1.0||||F
OBX|13|NM|751-8^NEU#^LN||3.65|10*9/L|2.00-7.00||||F
OBX|14|NM|731-0^LYM#^LN||1.55|10*9/L|0.80-4.00||||F
OBX|15|NM|742-7^MON#^LN||0.24|10*9/L|0.12-1.20||||F
OBX|16|NM|711-2^EOS#^LN||0.06|10*9/L|0.02-0.50||||F
OBX|17|NM|704-7^BAS#^LN||0.01|10*9/L|0.00-0.10||||F
OBX|18|NM|26477-0^*ALY#^LN||0.02|10*9/L|0.00-0.20||||F
OBX|19|NM|13046-8^*ALY%^LN||0.3|%|0.0-2.0||||F
OBX|20|NM|10000^*LIC#^99MRC||0.00|10*9/L|0.00-0.20||||F
OBX|21|NM|10001^*LIC%^99MRC||0.0|%|0.0-2.5||||F
OBX|22|NM|789-8^RBC^LN||4.57|10*12/L|4.00-5.50||||F
OBX|23|NM|718-7^HGB^LN||156|g/L|120-160||||F
OBX|24|NM|4544-3^HCT^LN||47.8|%|40.0-54.0||||F
OBX|25|NM|787-2^MCV^LN||104.5|fL|80.0-100.0||||F
OBX|26|NM|785-6^MCH^LN||34.2|pg|27.0-34.0||||F
OBX|27|NM|786-4^MCHC^LN||327|g/L|320-360||||F
OBX|28|NM|788-0^RDW-CV^LN||12.9|%|11.0-16.0||||F
OBX|29|NM|21000-5^RDW-SD^LN||58.0|fL|35.0-56.0||||F
OBX|30|NM|777-3^PLT^LN||181|10*9/L|100-300||||F
OBX|31|NM|32623-1^MPV^LN||10.1|fL|6.5-12.0||||F
OBX|32|NM|32207-3^PDW^LN||15.7||15.0-17.0||||F
OBX|33|NM|10002^PCT^99MRC||0.183|%|0.108-0.282||||F
OBX|34|IS|17790-7^WBC Left Shift?^LN||T||||||F
OBX|35|NM|15001^WBC Histogram. Left Line^99MRC||16||||||F
OBX|36|NM|15003^WBC Histogram. Middle Line^99MRC||77||||||F
OBX|37|ED|15008^WBC Histogram. BMP^99MRC||^Image^BMP^Base64^……WBC histogram bitmap data…||||||F
OBX|38|NM|15051^RBC Histogram. Left Line^99MRC||28||||||F
OBX|39|NM|15052^RBC Histogram. Right Line^99MRC||245||||||F
OBX|40|ED|15056^RBC Histogram. BMP^99MRC||^Image^BMP^Base64^……RBC histogram bitmap data…||||||F
OBX|41|NM|15111^PLT Histogram. Left Line^99MRC||5||||||F
OBX|42|NM|15112^PLT Histogram. Right Line^99MRC||56||||||F
OBX|43|ED|15116^PLT Histogram. BMP^99MRC||^Image^BMP^Base64^……PLT histogram bitmap data…||||||F
OBX|44|ED|15200^WBC DIFF Scattergram. LS-MS BMP^99MRC||^Image^BMP^Base64^……Diff scattergram bitmap
LS-MS data…||||||F
OBX|45|ED|15201^WBC DIFF Scattergram. LS-HS BMP^99MRC||^Image^BMP^Base64^……Diff scattergram bitmap
LS-HS data…||||||F
OBX|46|ED|15202^WBC DIFF Scattergram. HS-MS BMP^99MRC||^Image^BMP^Base64^……Diff scattergram bitmap
HS-MS data…||||||F
OBR|2||5|00002^Manual Count^99MRC
</textarea>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        </div>
    </div>


    <div class="max-w-full mx-auto p-6 bg-white border rounded-lg mt-10">
        <div class="mb-6 border-b pb-4">
            <h2 class="text-2xl font-bold text-gray-800">LIS Debugger & Parser</h2>
            <p class="text-sm text-gray-500">Simulasikan data mentah dari alat Mindray/Sysmex</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">
                    Raw Data Input (HL7/ASTM)
                </label>
                <textarea wire:model="rawContent"
                    class="w-full h-80 p-3 font-mono text-xs border border-gray-300 rounded-md focus:ring-blue-500 focus:border-blue-500 bg-gray-50"
                    placeholder="Paste pesan mentah di sini..."></textarea>

                <button wire:click="parseData" wire:loading.attr="disabled"
                    class="mt-4 w-full bg-orange-600 hover:bg-orange-700 text-white font-bold py-2 px-4 rounded transition">
                    <span wire:loading.remove>Parse & Chunk Data</span>
                    <span wire:loading>Processing...</span>
                </button>
            </div>

            <div>
                <div class="flex justify-between items-center mb-2">
                    <label class="block text-sm font-semibold text-gray-700">
                        JSON Output
                    </label>
                    @if ($jsonResult)
                        <button onclick="navigator.clipboard.writeText(document.getElementById('jsonOutput').value)"
                            class="text-xs text-blue-600 hover:underline">
                            Copy JSON
                        </button>
                    @endif
                </div>
                <textarea id="jsonOutput" readonly
                    class="w-full h-80 p-3 font-mono text-xs border border-gray-300 rounded-md bg-gray-900 text-green-400"
                    placeholder="Hasil JSON akan muncul di sini...">{{ $jsonResult }}</textarea>
            </div>
        </div>
        <div class="mt-8 bg-white border rounded-lg overflow-hidden shadow">
            <div class="bg-gray-50 px-4 py-3 border-b">
                <h3 class="font-bold text-gray-700">Preview Hasil Laboratorium</h3>
                <div class="text-xs text-gray-500">Sampel ID: {{ $patientResult->patient_id ?? '-' }}</div>
                <div class="text-xs text-gray-500">Patient name: {{ $patientResult->patient_name ?? '-' }}</div>
                <div class="text-xs text-gray-500">Patient DO: {{ $patientResult->patient_dob ?? '-' }}</div>
                <div class="text-xs text-gray-500">Gender: {{ $patientResult->patient_gender ?? '-' }}</div>
                <div class="text-xs text-gray-800 font-bold">Created At:
                    {{ $patientResult?->created_at?->format('d-m-Y H:i:s') ?? '-' }}
                </div>
            </div>

            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-100 text-xs uppercase text-gray-600">
                        <th class="px-4 py-2 border-b">Parameter</th>
                        <th class="px-4 py-2 border-b text-right">Hasil</th>
                        <th class="px-4 py-2 border-b">Satuan</th>
                        <th class="px-4 py-2 border-b text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="text-sm">
                    @forelse($savedResults as $item)
                        <tr class="hover:bg-blue-50">
                            <td class="px-4 py-2 border-b">{{ $item->parameter }}</td>
                            <td class="px-4 py-2 border-b text-right font-mono">
                                {{ number_format($item->value, 2, ',', '.') }}
                            </td>
                            <td class="px-4 py-2 border-b">{{ $item->unit }}</td>
                            <td class="px-4 py-2 border-b text-center">
                                <span class="{{ str_contains($item->flag, 'H') ? 'text-red-600' : 'text-green-600' }}">
                                    {{ $item->flag }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-400">
                                Belum ada data di database. Klik "Simpan" untuk memasukkan data.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
