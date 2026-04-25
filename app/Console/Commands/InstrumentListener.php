<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Livewire\LabParserHumastar; // Sesuaikan namespace logic Anda
use Illuminate\Support\Facades\Log;
use App\Services\InstrumentParseService;
use Carbon\Carbon;

class InstrumentListener extends Command
{
    protected $signature = 'instrument:listen {port=5000}';
    protected $description = 'Listen to Lab Instrument on a specific TCP port';

    public function handle()
    {
        $port = $this->argument('port');
        $address = '0.0.0.0'; // Terima dari semua IP (Laptop lain)

        // Buat Socket
        $socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        socket_bind($socket, $address, $port);
        socket_listen($socket);

        $this->info("Server LIS berjalan di port $port... Menunggu data alat.");

        while (true) {
            $client = socket_accept($socket);
            
            $input = "";
            $this->info("Koneksi masuk, menerima data...");

            // Loop untuk mengumpulkan semua potongan data (chunk)
            while (true) {
                $chunk = socket_read($client, 8192, PHP_BINARY_READ);
                
                if ($chunk === false || $chunk === "") {
                    break; 
                }

                $input .= $chunk;

                // Karakter \x1c adalah tanda akhir standar HL7 (File Separator)
                if (str_contains($chunk, "\x1c")) {
                    break;
                }
                
                // Timeout pendek agar tidak terjebak jika koneksi menggantung
                socket_set_option($client, SOL_SOCKET, SO_RCVTIMEO, array('sec' => 1, 'usec' => 0));
            }

            $now = Carbon::now()->format('d-m-Y H:i:s');

            if (!empty($input)) {
                $this->info("Data Diterima Secara Utuh di ". $now);
                
                // Sekarang lempar data yang sudah LENGKAP ke parser
                $this->processData($input);
            }

            socket_close($client);
        }
    }

    protected function processData($raw)
    {
        InstrumentParseService::handleIncomingData($raw);
        Log::info("Raw Data captured: " . $raw);
    }
}
