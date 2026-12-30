<label>Nome<input name="name" required maxlength="150" value="{{ $asset?->name }}" class="{{ $input }}"></label>
<label>Matricola<input name="serial" maxlength="100" value="{{ $asset?->serial }}" class="{{ $input }}"></label>
<label>Prezzo al giorno € (IVA esclusa)<input type="number" step="0.01" min="0" name="daily_price" required value="{{ $asset?->daily_price }}" class="{{ $input }}"></label>
<label>Cauzione €<input type="number" step="0.01" min="0" name="deposit" value="{{ $asset?->deposit }}" class="{{ $input }}"></label>
<label>IVA<select name="tax_rate_id" required class="{{ $input }}">@foreach ($taxRates as $rate)<option value="{{ $rate->id }}" @selected($asset?->tax_rate_id === $rate->id)>{{ $rate->name }}</option>@endforeach</select></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" @checked($asset?->is_active ?? true)> Noleggiabile</label>
