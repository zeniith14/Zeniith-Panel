@props(['wide' => false])
<!DOCTYPE html>
<html lang="it" class="h-full">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ config('app.name', 'Zeniith Panel') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans text-ink-700 antialiased">
    <div class="flex min-h-full flex-col items-center justify-center bg-gradient-to-br from-brand-600 to-brand-700 px-4 py-10">
        <div class="w-full {{ $wide ? 'max-w-[760px]' : 'max-w-[430px]' }} rounded-md border border-ink-200 bg-white px-6 py-6 shadow-[0_8px_30px_rgb(0_0_0/0.25)] sm:px-7">
            <img src="{{ asset('images/zeniith-logo.png') }}" alt="Zeniith" class="mx-auto mb-9 mt-4 max-h-32 w-auto max-w-[240px] object-contain">

            {{ $slot }}
        </div>

        @isset($footer)
            <div class="mt-6 max-w-[400px] text-center text-sm text-[#e9f8ee] [&_a]:text-white [&_a]:underline">
                {{ $footer }}
            </div>
        @endisset
    </div>
</body>
</html>
