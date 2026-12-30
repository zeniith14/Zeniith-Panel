<label>Titolo<input name="title" required maxlength="150" value="{{ $position?->title }}" class="{{ $input }}"></label>
<label>Sede<input name="location" maxlength="150" value="{{ $position?->location }}" class="{{ $input }}"></label>
<label class="md:col-span-2">Descrizione<textarea name="description" rows="4" class="{{ $input }}">{{ $position?->description }}</textarea></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_published" value="1" @checked($position?->is_published)> Pubblicata sulla pagina "Lavora con noi"</label>
