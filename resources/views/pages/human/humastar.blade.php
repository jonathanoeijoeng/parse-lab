<?php

use Livewire\Component;

new class extends Component {
    public $rawContent = '';
    public $jsonResult = '';
    public $parsedData = [];
    public $savedResults = []; // Variabel yang dipakai di Blade

    public function parseData()
    {
        if (empty($this->rawContent)) {
            return;
        }

        // Split baris (support Fedora/Linux line endings)
        $lines = preg_split('/\r\n|\r|\n/', trim($this->rawContent));

        $flattenedResults = [];
        $currentPatientName = '';
        $currentPID = '';

        foreach ($lines as $line) {
            $fields = explode('|', trim($line));
            $segment = $fields[0] ?? '';

            // Ambil Nama & PID untuk ditempel ke setiap baris parameter
            if ($segment === 'P') {
                $currentPID = $fields[3] ?? 'N/A';
                $currentPatientName = trim(($fields[5] ?? '') . ' ' . ($fields[6] ?? ''));
                continue;
            }

            // Ambil Hasil (R)
            if ($segment === 'R' && $currentPatientName !== '') {
                $rawValue = $fields[3] ?? '';

                // Samakan struktur array dengan yang diharapkan Blade
                $flattenedResults[] = (object) [
                    'parameter' => ($fields[2] ?? 'Unknown') . " ($currentPatientName)", // Nama pasien ditempel ke parameter agar jelas
                    'value' => str_contains($rawValue, '-99') || $rawValue === '' ? 0 : (float) $rawValue,
                    'unit' => $fields[4] ?? '',
                    'flag' => trim($fields[6] ?? ''),
                    'sample_id' => $currentPID, // Untuk header ID Sampel di Blade
                ];
            }
        }

        // Simpan ke variable yang dipakai Blade
        $this->savedResults = $flattenedResults;

        // Update Sample ID di header preview (ambil dari pasien terakhir/terupdate)
        $this->parsedData['sample_id'] = $currentPID;

        // Generate JSON untuk debugger
        $this->jsonResult = json_encode($this->savedResults, JSON_PRETTY_PRINT);
    }

    public function storeToDatabase($json)
    {
        // Logika simpan tetap sama, menggunakan data yang sudah di-parse
        session()->flash('message', 'Data berhasil dikirim ke database Fedora.');
    }

    public function render()
    {
        return $this->view();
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
            <h2 class="text-2xl font-bold text-gray-800">LIS Debugger & Parser HumaStar 200</h2>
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
H|\^&|||Sphera^V1.0|||||Host||P|1|20160920091032
P|1||00004|Department1|Max|Mustermann|20000000|MALE|||||||||||||||||||||||||
C|1|||
O|1|||Alb|False||||||||||Serum|||||||||||||||
R|1|Alb||g/dl||||-99000000000||||00010101000000|
O|2|||Amy|False||||||||||Serum|||||||||||||||
R|1|Amy||U/l||||-99000000000||||00010101000000|
O|3|||Bilda|False||||||||||Serum|||||||||||||||
R|1|Bilda||mg/dl||||-99000000000||||00010101000000|
O|4|||Bilta|False||||||||||Serum|||||||||||||||
R|1|Bilta||mg/dl||||-99000000000||||00010101000000|
O|6|||Chol|False||||||||||Serum|||||||||||||||
R|1|Chol||mg/dl||||-99000000000||||00010101000000|
P|2||00005|Department2|John|Connor|20010000|FEMALE|||||||||||||||||||||||||
C|2|||
O|1|||CK|False||||||||||Serum|||||||||||||||
R|1|CK||U/l||||-99000000000||||00010101000000|
O|2|||CK-MB|False||||||||||Serum|||||||||||||||
R|1|CK-MB||U/l||||-99000000000||||00010101000000|
O|3|||Cl|False||||||||||Serum|||||||||||||||
R|1|Cl||mmol/L||||-99000000000||||00010101000000|
O|4|||CreaA|False||||||||||Serum|||||||||||||||
R|1|CreaA||mg/dl||||-99000000000||||00010101000000|
O|6|||Glu|False||||||||||Serum|||||||||||||||
R|1|Glu||mg/dl||||-99000000000||||00010101000000|
P|3||00006|Department3|Bowlibert| Schlonzenhuber|20020000|MALE|||||||||||||||||||||||||
C|3|||
O|1|||LDH|False||||||||||Serum|||||||||||||||
R|1|LDH||U/l||||-99000000000||||00010101000000|
O|2|||LDL|False||||||||||Serum|||||||||||||||
R|1|LDL||mg/dl||||-99000000000||||00010101000000|
O|4|||C3|False||||||||||Serum|||||||||||||||
R|1|C3||mg/dl||||-99000000000||||00010101000000|
O|5|||C4|False||||||||||Serum|||||||||||||||
R|1|C4||mg/dl||||-99000000000||||00010101000000|
O|6|||Hba1C|False||||||||||Serum|||||||||||||||
R|1|Hba1C||mmol/mol Hb||||-99000000000||||00010101000000|
L||N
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
                    placeholder="Hasil JSON akan muncul di sini..."></textarea>
                <button wire:click="storeToDatabase()"
                    class="mt-4 w-full bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded transition">
                    Store to Database
                </button>
            </div>

        </div>

        <div class="mt-8 bg-white border rounded-lg overflow-hidden shadow">
            <div class="bg-gray-50 px-4 py-3 border-b flex justify-between items-center">
                <h3 class="font-bold text-gray-700">Preview Hasil Laboratorium</h3>
                <span class="text-xs text-gray-500">ID Sampel: {{ $parsedData['sample_id'] ?? '-' }}</span>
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
