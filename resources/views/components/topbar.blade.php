@props(['title' => 'Dashboard'])

<header class="sticky top-0 z-30 flex h-12 shrink-0 items-center gap-4 border-b border-ink-200 bg-white px-4 sm:px-6">
    {{-- Hamburger mobile --}}
    <button
        @click="$store.ui.sidebarOpen = true"
        type="button"
        aria-label="Apri navigazione principale"
        class="flex h-9 w-9 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-ink-900 lg:hidden"
    >
        <x-icon name="menu" class="h-5 w-5" />
    </button>

    <div class="min-w-0">
        <h1 class="truncate text-base font-semibold text-ink-800">{{ $title }}</h1>
    </div>

    <div class="ml-auto flex items-center gap-2">
        {{-- Notifiche --}}
        @php
            $unreadNotifications = auth()->user()?->unreadNotifications()->latest()->limit(8)->get() ?? collect();
            $unreadCount = auth()->user()?->unreadNotifications()->count() ?? 0;
        @endphp
        <div x-data="{ open: false }" class="relative">
            <button
                @click="open = !open"
                type="button"
                aria-label="Apri notifiche"
                :aria-expanded="open"
                class="relative flex h-9 w-9 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-ink-900"
            >
                <x-icon name="bell" class="h-5 w-5" />
                @if ($unreadCount > 0)
                    <span class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-brand-500 ring-2 ring-white"></span>
                @endif
            </button>

            <div
                x-show="open"
                x-cloak
                @click.outside="open = false"
                x-transition:enter="transition ease-spring duration-200"
                x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="absolute right-0 z-40 mt-2 w-80 origin-top-right rounded-xl border border-ink-200 bg-white p-1.5 shadow-xl shadow-ink-900/10"
            >
                <div class="flex items-center justify-between px-2 py-1.5">
                    <span class="text-sm font-semibold text-ink-800">Notifiche</span>
                    @if ($unreadCount > 0)
                        <form method="POST" action="{{ route('notifications.read-all') }}">
                            @csrf
                            <button type="submit" class="text-xs font-medium text-brand-600 hover:text-brand-700">Segna tutte come lette</button>
                        </form>
                    @endif
                </div>

                @forelse ($unreadNotifications as $notification)
                    <a
                        href="{{ route('notifications.open', $notification->id) }}"
                        class="flex items-start gap-2.5 rounded-lg px-2.5 py-2 text-sm transition hover:bg-ink-50"
                    >
                        <x-icon
                            :name="$notification->data['level'] === 'critical' ? 'alert-triangle' : 'bell'"
                            class="mt-0.5 h-4 w-4 shrink-0 {{ $notification->data['level'] === 'critical' ? 'text-critical-600' : 'text-warning-600' }}"
                        />
                        <span class="min-w-0">
                            <span class="block truncate font-medium text-ink-800">{{ $notification->data['title'] }}</span>
                            <span class="block truncate text-xs text-ink-500">{{ $notification->data['message'] }}</span>
                        </span>
                    </a>
                @empty
                    <p class="px-2.5 py-3 text-center text-sm text-ink-400">Nessuna notifica</p>
                @endforelse
            </div>
        </div>

    </div>
</header>
