<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Parser</title>
    <script src="https://cdn.tailwindcss.com"></script>
    @livewireStyles
    {!! ToastMagic::styles() !!}
</head>

<body class="bg-gray-100">
    <nav class="bg-teal-500 shadow-lg mb-8">
        <div class="max-w-6xl mx-auto px-4">
            <div class="flex justify-between items-center py-4">
                <div class="flex space-x-7">
                    <div class="flex items-center">
                        <span class="font-bold text-white text-lg">LIS Middleware</span>
                    </div>

                    <div class="hidden md:flex items-center space-x-1">
                        <a href="{{ route('humacount5d') }}"
                            class="py-2 px-3 text-white rounded {{ request()->routeIs('humacount5d') ? 'bg-teal-700' : 'hover:bg-teal-800' }} transition duration-300">
                            HumaCount 5D
                        </a>

                        <a href="{{ route('humastar') }}"
                            class="py-2 px-3 text-white rounded {{ request()->routeIs('humastar') ? 'bg-teal-700' : 'hover:bg-teal-800' }} transition duration-300">
                            HumaStar 200
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <main class="container mx-auto">
        {{ $slot }}
    </main>

    @livewireScripts
    {!! ToastMagic::scripts() !!}
</body>

</html>
