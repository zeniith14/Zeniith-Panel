@extends('layouts.app')

@section('title', 'Report ore')

@section('content')
    @php
        $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $h = fn (float $value): string => rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    @endphp
    <div class="space-y-4">
        @include('projects::timesheets._tabs')

        <form method="GET" class="flex flex-wrap items-end gap-2">
            <label class="text-xs font-medium text-ink-600">Dal <input type="date" name="from" value="{{ $from }}" class="{{ $input }} mt-1 block"></label>
            <label class="text-xs font-medium text-ink-600">Al <input type="date" name="to" value="{{ $to }}" class="{{ $input }} mt-1 block"></label>
            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Mostra</button>
        </form>

        @foreach (['Per persona' => $byPerson, 'Per progetto' => $byProject] as $title => $rows)
            <section class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
                <table class="w-full text-sm tabular-nums">
                    <caption class="border-b border-ink-200 px-3 py-2 text-left font-semibold text-ink-900">{{ $title }}</caption>
                    <thead class="bg-ink-50 text-xs text-ink-600">
                        <tr><th scope="col" class="px-3 py-2 text-left">Nome</th><th scope="col" class="px-3 py-2 text-right">Ore</th><th scope="col" class="px-3 py-2 text-right">Da fatturare al cliente</th></tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($rows as $row)
                            <tr><th scope="row" class="px-3 py-2 text-left font-medium">{{ $row['label'] }}</th><td class="px-3 py-2 text-right">{{ $h($row['hours']) }}</td><td class="px-3 py-2 text-right">{{ $h($row['billable']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-4 text-center text-ink-500">Nessuna ora nel periodo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        @endforeach

        @if ($interventions->isNotEmpty())
            <section class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
                <table class="w-full text-sm tabular-nums">
                    <caption class="border-b border-ink-200 px-3 py-2 text-left font-semibold text-ink-900">Ore sugli interventi</caption>
                    <tbody class="divide-y divide-ink-100">
                        @foreach ($interventions as $row)
                            <tr><th scope="row" class="px-3 py-2 text-left font-medium">{{ $row['label'] }}</th><td class="px-3 py-2 text-right">{{ $h($row['hours']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        @if ($toBill->isNotEmpty())
            <section class="rounded-2xl border border-ink-200 bg-white p-4">
                <h2 class="font-semibold text-ink-900">Ore non ancora fatturate</h2>
                <ul class="mt-2 divide-y divide-ink-100 text-sm">
                    @foreach ($toBill as $project)
                        <li class="flex flex-wrap items-center gap-3 py-2">
                            <span class="mr-auto">{{ $project->number }} {{ $project->name }} · {{ $project->customer->name }}</span>
                            <span class="tabular-nums">{{ $h((float) $project->unbilled_hours) }} h × {{ number_format((float) $project->hourly_rate, 2, ',', '.') }} €</span>
                            <form method="POST" action="{{ route('timesheets.invoice', $project) }}">
                                @csrf
                                <button class="rounded-xl border border-ink-200 px-3 py-1.5 font-semibold hover:bg-ink-50">Fattura le ore</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
