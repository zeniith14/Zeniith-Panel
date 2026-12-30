<label>Nome<input name="name" required maxlength="150" value="{{ $point?->name }}" class="{{ $input }}"></label>
<label>Articolo<select name="catalog_item_id" class="{{ $input }}"><option value="">Tutti</option>@foreach ($items as $item)<option value="{{ $item->id }}" @selected($point?->catalog_item_id === $item->id)>{{ $item->name }}</option>@endforeach</select></label>
<label class="md:col-span-2">Istruzioni<textarea name="instructions" rows="2" class="{{ $input }}">{{ $point?->instructions }}</textarea></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" @checked($point?->is_active ?? true)> Attivo</label>
