<label>Nome<input name="name" required maxlength="150" value="{{ $item?->name }}" class="{{ $input }}"></label>
<label>Matricola<input name="serial" maxlength="100" value="{{ $item?->serial }}" class="{{ $input }}"></label>
<label>Dove si trova<input name="location" maxlength="150" value="{{ $item?->location }}" class="{{ $input }}"></label>
<label>Responsabile<select name="owner_id" class="{{ $input }}"><option value="">Nessuno</option>@foreach ($users as $person)<option value="{{ $person->id }}" @selected($item?->owner_id === $person->id)>{{ $person->name }}</option>@endforeach</select></label>
<label>Manutenzione ogni (giorni)<input type="number" min="1" max="3650" name="period_days" value="{{ $item?->period_days }}" class="{{ $input }}"></label>
<label>Prossima il<input type="date" name="next_on" value="{{ $item?->next_on?->toDateString() }}" class="{{ $input }}"></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" @checked($item?->is_active ?? true)> In uso</label>
