<label>Nome<input name="name" required maxlength="150" value="{{ old('name', $event?->name) }}" class="{{ $input }}"></label>
<label>Dove<input name="location" maxlength="200" value="{{ old('location', $event?->location) }}" class="{{ $input }}"></label>
<label>Inizio<input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $event?->starts_at->format('Y-m-d\TH:i')) }}" class="{{ $input }}"></label>
<label>Fine<input type="datetime-local" name="ends_at" value="{{ old('ends_at', $event?->ends_at?->format('Y-m-d\TH:i')) }}" class="{{ $input }}"></label>
<label>Posti (vuoto = senza limite)<input type="number" min="1" name="seats" value="{{ old('seats', $event?->seats) }}" class="{{ $input }}"></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $event?->is_published))> Pubblicato</label>
<label class="md:col-span-2">Descrizione<textarea name="description" rows="3" class="{{ $input }}">{{ old('description', $event?->description) }}</textarea></label>
