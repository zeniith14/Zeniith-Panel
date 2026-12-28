@extends('layouts.app')

@section('title', 'Accessi cartella · '.$customer->name)

@section('content')
    <div class="mx-auto max-w-4xl space-y-5">
        <div>
            <a href="{{ $item->is_root ? route('customer-folders.index', $customer) : route('customer-folders.show', [$customer, $item]) }}" class="text-sm font-medium text-ink-500 hover:text-brand-600">← Torna alle cartelle</a>
            <h1 class="mt-2 text-xl font-light text-ink-800">Accessi: {{ $item->name }}</h1>
            <p class="mt-1 text-sm text-ink-500">Il permesso impostato qui prevale su quello ereditato dalla cartella superiore. “Blocca” nega esplicitamente l’accesso.</p>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('customer-folders.permissions.update', [$customer, $item]) }}" class="overflow-hidden border border-ink-200 bg-white">
            @csrf @method('PUT')
            @php($grantIndex = 0)

            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="font-semibold text-ink-900">Persone</h2>
            </div>
            <div class="divide-y divide-ink-100">
                @forelse ($users as $user)
                    @php($grant = $currentGrants->get('user:'.$user->id))
                    <div class="grid gap-3 px-5 py-3 sm:grid-cols-[1fr_13rem] sm:items-center">
                        <div><p class="text-sm font-medium text-ink-800">{{ $user->name }}</p><p class="text-xs text-ink-400">{{ $user->email }}</p></div>
                        <input type="hidden" name="grants[{{ $grantIndex }}][type]" value="user">
                        <input type="hidden" name="grants[{{ $grantIndex }}][id]" value="{{ $user->id }}">
                        <select name="grants[{{ $grantIndex }}][level]" class="rounded-xl border-ink-200 text-sm">
                            <option value="">Eredita</option>
                            <option value="none" @selected($grant?->level === 'none')>Blocca</option>
                            <option value="view" @selected($grant?->level === 'view')>Visualizza</option>
                            <option value="edit" @selected($grant?->level === 'edit')>Modifica</option>
                            <option value="manage" @selected($grant?->level === 'manage')>Gestisce anche gli accessi</option>
                        </select>
                    </div>
                    @php($grantIndex++)
                @empty
                    <p class="px-5 py-4 text-sm text-ink-400">Nessun altro utente presente.</p>
                @endforelse
            </div>

            <div class="border-y border-ink-100 bg-ink-50/60 px-5 py-4"><h2 class="font-semibold text-ink-900">Ruoli</h2></div>
            <div class="divide-y divide-ink-100">
                @forelse ($roles as $role)
                    @php($grant = $currentGrants->get('role:'.$role->id))
                    <div class="grid gap-3 px-5 py-3 sm:grid-cols-[1fr_13rem] sm:items-center">
                        <p class="text-sm font-medium text-ink-800">{{ $role->name }}</p>
                        <input type="hidden" name="grants[{{ $grantIndex }}][type]" value="role">
                        <input type="hidden" name="grants[{{ $grantIndex }}][id]" value="{{ $role->id }}">
                        <select name="grants[{{ $grantIndex }}][level]" class="rounded-xl border-ink-200 text-sm">
                            <option value="">Eredita</option>
                            <option value="none" @selected($grant?->level === 'none')>Blocca</option>
                            <option value="view" @selected($grant?->level === 'view')>Visualizza</option>
                            <option value="edit" @selected($grant?->level === 'edit')>Modifica</option>
                            <option value="manage" @selected($grant?->level === 'manage')>Gestisce anche gli accessi</option>
                        </select>
                    </div>
                    @php($grantIndex++)
                @empty
                    <p class="px-5 py-4 text-sm text-ink-400">Nessun ruolo configurato.</p>
                @endforelse
            </div>

            <div class="flex justify-end border-t border-ink-100 bg-ink-50 px-5 py-4">
                <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Salva accessi</button>
            </div>
        </form>
    </div>
@endsection
