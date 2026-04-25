{{-- <x-header header="Farmasi"
    description="Modul pengelolaan resep masuk, validasi stok obat, dan finalisasi penyerahan obat kepada pasien. <br>Terintegrasi langsung dengan SatuSehat untuk pelaporan <b>MedicationRequest</b> dan <b>MedicationDispense</b> secara real-time." /> --}}

<div class="flex gap-2 p-1 rounded-lg my-4 md:my-0 w-fit mt-8">
    <a href="{{ route('humacount5d') }}" wire:navigate
        class="px-4 py-2 rounded-md text-sm font-medium transition {{ $currentRoute === 'humacount5d' ? 'bg-white shadow text-green-600' : 'text-gray-500 hover:text-gray-700' }}">
        HumaCount 5D
    </a>

    <a href="{{ route('humastar') }}" wire:navigate
        class="px-4 py-2 rounded-md text-sm font-medium transition {{ $currentRoute === 'humastar' ? 'bg-white shadow text-green-600' : 'text-gray-500 hover:text-gray-700' }}">
        HumaStar
    </a>
</div>
