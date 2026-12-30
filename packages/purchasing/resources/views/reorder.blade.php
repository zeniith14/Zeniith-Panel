@extends('layouts.app')

@section('title', 'Da riordinare')

@section('content')
    @php
        $qty = fn (string $value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
    @endphp
    <div class="space-y-4">
        @include('purchasing::_messages')
        <a href="{{ route('purchasing.requests.index') }}" class="text-sm font-medium text-brand-600">Richieste di acquisto</a>

        <form method="POST" action="{{ route('purchasing.reorder.store') }}" class="overflow-x-auto rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            <p class="mb-3 text-sm text-ink-500">Voci in cui giacenza e merce in arrivo sono sotto la scorta minima (somma di tutti i magazzini).</p>
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase text-ink-400">
                    <tr>
                        <th class="py-2"><span class="sr-only">Scegli</span></th>
                        <th class="py-2">Voce</th>
                        <th class="py-2 text-right">Giacenza</th>
                        <th class="py-2 text-right">In arrivo</th>
                        <th class="py-2 text-right">Minima / massima</th>
                        <th class="py-2 text-right">Da ordinare</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($rows as $id => $row)
                        <tr>
                            <td class="py-2"><input type="checkbox" name="items[]" value="{{ $id }}" id="reorder-{{ $id }}" checked></td>
                            <td class="py-2"><label for="reorder-{{ $id }}">{{ $row['item']->sku }} · {{ $row['item']->name }}</label></td>
                            <td class="py-2 text-right">{{ $qty($row['on_hand']) }}</td>
                            <td class="py-2 text-right">{{ $qty($row['incoming']) }}</td>
                            <td class="py-2 text-right">{{ $qty($row['min']) }} / {{ $qty($row['max']) }}</td>
                            <td class="py-2 text-right font-semibold">{{ $qty($row['quantity']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-ink-400">Niente da riordinare. Le soglie si impostano dalla scheda di magazzino di ogni voce.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($rows !== [])
                <button class="mt-3 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea le richieste di acquisto</button>
            @endif
        </form>
    </div>
@endsection
