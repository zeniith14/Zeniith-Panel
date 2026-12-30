<label>Nome<input name="name" required maxlength="100" value="{{ $category?->name }}" class="{{ $input }}"></label>
<label>Approva<select name="approver_id" required class="{{ $input }}">@foreach ($users as $person)<option value="{{ $person->id }}" @selected($category?->approver_id === $person->id)>{{ $person->name }}</option>@endforeach</select></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" @checked($category?->is_active ?? true)> Attiva</label>
