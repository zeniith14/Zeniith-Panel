@extends('layouts.app')

@section('title', 'Plugin')

@section('content')

    <div class="mb-6">
        <h2 class="text-xl font-light text-ink-800">Plugin</h2>
        <p class="mt-1 text-sm text-ink-500">
            Attiva solo le parti che ti servono. Disattivare un plugin lo toglie dai menu ma non cancella i suoi dati:
            li ritrovi quando lo riattivi.
        </p>
    </div>

    @error('plugin')
        <div role="alert" class="mb-4 rounded-xl bg-critical-50 px-4 py-3 text-sm font-medium text-critical-700">{{ $message }}</div>
    @enderror

    <ul
        x-data="{ busy: null }"
        @pageshow.window="if ($event.persisted) busy = null"
        class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
    >
        @foreach ($plugins->selectable() as $plugin)
            @php
                $isEnabled = $plugins->isEnabled($plugin->package);
                $dependents = $plugins->enabledDependents($plugin->package);
            @endphp
            <li class="flex flex-col rounded-2xl border border-ink-200 bg-white p-4 shadow-sm shadow-ink-900/5">
                <div class="flex flex-1 items-start gap-3">
                    <x-plugin-card :plugin="$plugin" :requires="$plugins->all()->only($plugin->requires)">
                        @if ($isEnabled)
                            <span class="zn-badge bg-success-50 text-success-700">Attivo</span>
                        @endif
                    </x-plugin-card>
                </div>

                <form
                    method="POST"
                    action="{{ $isEnabled ? route('admin.plugins.disable') : route('admin.plugins.enable') }}"
                    @submit="if (busy) { $event.preventDefault(); return; } busy = @js($plugin->package)"
                    class="mt-4 flex items-center justify-between gap-3 border-t border-ink-100 pt-3"
                >
                    @csrf
                    <input type="hidden" name="plugin" value="{{ $plugin->package }}">
                    <span class="text-xs text-ink-500">
                        @if ($isEnabled && $dependents->isNotEmpty())
                            Serve a {{ $dependents->pluck('name')->join(', ', ' e ') }}
                        @endif
                    </span>
                    <button
                        type="submit"
                        aria-label="{{ $isEnabled ? 'Disattiva' : 'Attiva' }} {{ $plugin->name }}"
                        @if ($isEnabled && $dependents->isNotEmpty())
                            disabled
                        @else
                            :disabled="busy !== null"
                            :aria-busy="busy === @js($plugin->package)"
                        @endif
                        class="shrink-0 rounded-lg px-3 py-1.5 text-sm font-medium transition-opacity duration-150 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-300 disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none
                            {{ $isEnabled ? 'border border-ink-200 text-ink-700 hover:bg-ink-50' : 'bg-brand-600 text-white hover:bg-brand-700' }}"
                    >
                        <span x-show="busy !== @js($plugin->package)">{{ $isEnabled ? 'Disattiva' : 'Attiva' }}</span>
                        <span x-show="busy === @js($plugin->package)" x-cloak>{{ $isEnabled ? 'Disattivazione…' : 'Attivazione…' }}</span>
                    </button>
                </form>
            </li>
        @endforeach
    </ul>

@endsection
