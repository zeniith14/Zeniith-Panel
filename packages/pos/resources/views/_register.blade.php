<label>Nome<input name="name" required maxlength="100" value="{{ $register?->name }}" class="{{ $input }}"></label>
@if ($warehouses !== [])<label>Magazzino da scaricare<select name="warehouse_id" class="{{ $input }}"><option value="">Nessuno</option>@foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected($register?->warehouse_id === $id)>{{ $name }}</option>@endforeach</select></label>@endif
<label class="flex items-center gap-1.5"><input type="checkbox" name="has_tables" value="1" @checked($register?->has_tables)> Ha i tavoli</label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" @checked($register?->is_active ?? true)> In uso</label>
