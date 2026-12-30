@extends('layouts.public')

@section('title', 'Carrello')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    <p><a class="text-brand-600" href="{{ route('store.index') }}">← Continua a guardare</a></p>
    @if ($rows === [])
        <p class="{{ $card }}">Il carrello è vuoto.</p>
    @else
        <div class="{{ $card }}">
            @foreach ($rows as $row)
                <form method="POST" action="{{ route('store.update') }}" class="flex items-center gap-2 py-1">@csrf<input type="hidden" name="product_id" value="{{ $row['product']->id }}"><span class="mr-auto">{{ $row['product']->item->name }}</span>
                    <input type="number" name="quantity" min="0" max="999" value="{{ $row['quantity'] }}" aria-label="Quantità" class="w-20 rounded-xl border border-ink-200 px-2 py-1"><button class="text-brand-600">Aggiorna</button><span class="w-24 text-right">€ {{ number_format((float) $row['amount'], 2, ',', '.') }}</span></form>
            @endforeach
            <p class="mt-2 text-right text-base font-semibold">Totale € {{ number_format((float) $total, 2, ',', '.') }} (IVA compresa)</p>
        </div>
        <form method="POST" action="{{ route('store.order') }}" class="space-y-3 {{ $card }}">
            @csrf
            <label class="block">Nome e cognome<input name="name" required maxlength="150" autocomplete="name" value="{{ old('name') }}" class="{{ $input }}"></label>
            <label class="block">Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}" class="{{ $input }}"></label>
            <label class="block">Telefono<input name="phone" maxlength="60" autocomplete="tel" value="{{ old('phone') }}" class="{{ $input }}"></label>
            <label class="block">Indirizzo di consegna<input name="address" required maxlength="500" autocomplete="street-address" value="{{ old('address') }}" class="{{ $input }}"></label>
            <label class="block">Pagamento<select name="payment" class="{{ $input }}">@foreach (\Modules\Shop\Models\Order::PAYMENTS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
            <label class="flex items-start gap-2"><input type="checkbox" name="consent" value="1" required class="mt-1"> Acconsento al trattamento dei miei dati per l’ordine.</label>
            <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Invia l’ordine</button>
        </form>
    @endif
@endsection
