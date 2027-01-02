<!DOCTYPE html>
<html lang="it" class="h-full bg-ink-50">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>@yield('title', 'Dashboard') · Zeniith Panel</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="h-full font-sans text-ink-800 antialiased">
    {{-- x-data qui è obbligatorio, anche vuoto: senza un antenato x-data,
         Alpine non "cammina" dentro questo sottoalbero e nessuna direttiva
         (@click, x-show, ecc.) su sidebar/topbar viene mai collegata,
         anche se sintatticamente corretta. Bug scoperto testando il nuovo
         bottone Tutorial, ma preesistente: colpiva già l'hamburger mobile
         della topbar. --}}
    <div x-data class="flex h-full">
        <x-sidebar />

        <div class="flex min-w-0 flex-1 flex-col">
            <x-topbar :title="trim($__env->yieldContent('title', 'Dashboard'))" />

            <div class="flex min-h-0 flex-1">
            <main class="scrollbar-thin relative min-w-0 flex-1 overflow-y-auto p-4 sm:p-5 lg:p-6">
                @if (session('status'))
                    <div
                        x-data="{ show: true }"
                        x-show="show"
                        x-init="setTimeout(() => show = false, 4000)"
                        x-transition:enter="transition ease-spring duration-300"
                        x-transition:enter-start="opacity-0 -translate-y-2"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-200"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        class="mb-4 flex items-center gap-2 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm font-medium text-success-700"
                    >
                        <x-icon name="check-circle" class="h-4.5 w-4.5 shrink-0" />
                        {{ session('status') }}
                    </div>
                @endif

                <x-update-notice />

                @yield('content')
            </main>

            @hasSection('aside')
                <aside aria-label="Pannello laterale" class="scrollbar-thin hidden w-80 shrink-0 overflow-y-auto border-l border-ink-200 bg-white xl:block">
                    @yield('aside')
                </aside>
            @endif
            </div>
        </div>
    </div>

    <x-tour-overlay />

    @stack('modals')
    @stack('scripts')
</body>
</html>
