@extends('layouts.app')

@section('title', 'Cestino · '.$customer->name)

@section('content')
    <div class="space-y-5">
        <div>
            <a href="{{ route('customer-folders.index', $customer) }}" class="text-sm font-medium text-ink-500 hover:text-brand-600">← Torna alle cartelle</a>
            <h1 class="mt-2 text-xl font-light text-ink-800">Cestino di {{ $customer->name }}</h1>
            <p class="mt-1 text-sm text-ink-500">Gli elementi vengono eliminati definitivamente dopo 30 giorni.</p>
        </div>

        <div class="overflow-hidden border border-ink-200 bg-white">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-ink-100 text-xs uppercase tracking-wide text-ink-600"><tr><th class="px-5 py-3">Elemento</th><th class="px-5 py-3">Eliminato</th><th class="px-5 py-3">Da</th><th class="px-5 py-3 text-right">Azioni</th></tr></thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($items as $item)
                            <tr>
                                <td class="px-5 py-4"><span class="font-semibold text-ink-800">{{ $item->name }}</span><span class="ml-2 text-xs text-ink-400">{{ $item->isFolder() ? 'Cartella' : 'File' }}</span></td>
                                <td class="px-5 py-4 text-ink-500">{{ $item->deleted_at->toDisplayTimezone()->format('d/m/Y H:i') }}</td>
                                <td class="px-5 py-4 text-ink-500">{{ $item->deleter?->name ?? 'Sistema' }}</td>
                                <td class="px-5 py-4"><div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('customer-folders.restore', [$customer, $item]) }}">@csrf<button class="rounded-lg border border-ink-200 px-3 py-1.5 text-xs font-semibold text-ink-700">Ripristina</button></form>
                                    <form method="POST" action="{{ route('customer-folders.force-destroy', [$customer, $item]) }}" onsubmit="return confirm('Eliminare definitivamente questo elemento e tutto il suo contenuto?')">@csrf @method('DELETE')<button class="rounded-lg border border-critical-200 px-3 py-1.5 text-xs font-semibold text-critical-700">Elimina definitivamente</button></form>
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-14 text-center text-ink-400">Il cestino è vuoto.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
