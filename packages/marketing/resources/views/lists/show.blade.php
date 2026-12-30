@extends('layouts.app')

@section('title', "Lista: {$list->name}")

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('marketing.lists.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Liste contatti</a>
            <h1 class="mt-1 text-xl font-semibold text-ink-900">{{ $list->name }}</h1>
            @if ($list->description)<p class="text-sm text-ink-500">{{ $list->description }}</p>@endif
        </div>
        @can('marketing.create')
            <form method="POST" action="{{ route('marketing.lists.import-customers', $list) }}">
                @csrf
                <input type="hidden" name="only_active" value="1" />
                <button type="submit" class="rounded-xl border border-brand-200 bg-brand-50 px-4 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-100">
                    Importa clienti attivi
                </button>
            </form>
        @endcan
    </div>

    @include('marketing::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    @can('marketing.create')
        <form method="POST" action="{{ route('marketing.lists.subscribers.store', $list) }}" class="mb-5 flex flex-wrap gap-2 rounded-2xl border border-ink-100 bg-white p-4">
            @csrf
            <input type="email" name="email" required placeholder="email@esempio.test *" class="min-w-52 flex-1 rounded-xl border border-ink-200 px-3 py-2 text-sm" />
            <input type="text" name="name" placeholder="Nome" class="rounded-xl border border-ink-200 px-3 py-2 text-sm" />
            <input type="text" name="company" placeholder="Azienda" class="rounded-xl border border-ink-200 px-3 py-2 text-sm" />
            <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Aggiungi</button>
        </form>
    @endcan

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Email</th>
                    <th class="px-4 py-2.5">Nome / Azienda</th>
                    <th class="px-4 py-2.5">Cliente</th>
                    <th class="px-4 py-2.5">Stato</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($subscribers as $sub)
                    <tr>
                        <td class="px-4 py-2.5 font-medium text-ink-900">{{ $sub->email }}</td>
                        <td class="px-4 py-2.5 text-xs text-ink-600">{{ collect([$sub->name, $sub->company])->filter()->implode(' · ') ?: '—' }}</td>
                        <td class="px-4 py-2.5 text-xs">
                            @if ($sub->customer)
                                <a href="{{ route('clients.show', $sub->customer) }}" class="text-brand-600 hover:underline">{{ $sub->customer->code }}</a>
                            @else — @endif
                        </td>
                        <td class="px-4 py-2.5">
                            <span class="zn-badge {{ $sub->status === 'subscribed' ? 'bg-success-50 text-success-700' : 'bg-ink-100 text-ink-500' }}">{{ $statuses[$sub->status] ?? $sub->status }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-right text-xs">
                            @can('marketing.manage')
                                <form method="POST" action="{{ route('marketing.lists.subscribers.status', [$list, $sub]) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $sub->status === 'subscribed' ? 'unsubscribed' : 'subscribed' }}" />
                                    <button type="submit" class="text-ink-600 hover:underline">{{ $sub->status === 'subscribed' ? 'Disiscrivi' : 'Riattiva' }}</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-ink-400">Nessun contatto nella lista.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $subscribers->links() }}</div>
</div>
@endsection
