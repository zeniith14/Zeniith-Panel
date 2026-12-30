@extends('layouts.app')

@section('title', $order->number)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('manufacturing.index') }}" class="text-sm text-brand-600">← Produzione</a>
        <div class="{{ $card }} flex flex-wrap items-center gap-3 text-sm">
            <p class="mr-auto"><strong>{{ $order->item->name }} × {{ (float) $order->quantity }}</strong> <span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Manufacturing\Models\Production::STATUSES[$order->status] }}</span></p>
            @can('manufacturing.produce')
                @if (in_array($order->status, ['draft', 'confirmed'], true))
                    <form method="POST" action="{{ route('manufacturing.move', $order->id) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        @if ($order->status === 'confirmed' && $warehouses !== [])
                            <select name="warehouse_id" aria-label="Magazzino" class="{{ $input }}">@foreach ($warehouses as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                        @endif
                        <button name="action" value="{{ $order->status === 'draft' ? 'confirm' : 'produce' }}" class="{{ $primary }}">{{ $order->status === 'draft' ? 'Conferma' : 'Produci' }}</button>
                        <button name="action" value="cancel" class="text-critical-600">Annulla</button>
                    </form>
                @endif
            @endcan
        </div>
        @if ($order->status === 'confirmed' && $blocking)<p class="{{ $card }} text-sm text-warning-700">{{ $blocking }}</p>@endif
        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold">Componenti</h2>
            @foreach ($order->lines as $line)<p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $line->item->name }}</span><span>{{ (float) $line->quantity }}</span></p>@endforeach
        </div>
        @if ($order->steps->isNotEmpty())
            <div class="{{ $card }} text-sm">
                <h2 class="font-semibold">Lavorazioni</h2>
                @foreach ($order->steps as $step)
                    <div class="flex items-center gap-3 border-t border-ink-100 py-1"><span class="mr-auto">{{ $step->name }}</span>
                        @if ($step->done_at)<span class="text-ink-500">Fatta il {{ $step->done_at->toDisplayTimezone()->format('d/m/Y H:i') }}</span>
                        @elseif ($order->status === 'confirmed')
                            @can('manufacturing.produce')<form method="POST" action="{{ route('manufacturing.step', [$order->id, $step->id]) }}">@csrf<button class="font-medium text-brand-600">Segna fatta</button></form>@endcan
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
