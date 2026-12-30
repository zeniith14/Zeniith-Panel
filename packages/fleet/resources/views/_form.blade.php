<label class="text-sm">Targa<input name="plate" required maxlength="20" value="{{ old('plate', $vehicle?->plate) }}" class="{{ $input }}"></label>
<label class="text-sm">Modello<input name="model" required maxlength="150" value="{{ old('model', $vehicle?->model) }}" class="{{ $input }}"></label>
<label class="text-sm">Autista
    <select name="driver_id" class="{{ $input }}"><option value="">Nessuno</option>@foreach ($users as $person)<option value="{{ $person->id }}" @selected((int) old('driver_id', $vehicle?->driver_id) === $person->id)>{{ $person->name }}</option>@endforeach</select>
</label>
<label class="text-sm">Alimentazione<input name="fuel" maxlength="30" value="{{ old('fuel', $vehicle?->fuel) }}" class="{{ $input }}"></label>
<label class="text-sm">Chilometri<input type="number" min="0" name="odometer" required value="{{ old('odometer', $vehicle?->odometer ?? 0) }}" class="{{ $input }}"></label>
<label class="text-sm md:col-span-2">Note<textarea name="notes" rows="2" class="{{ $input }}">{{ old('notes', $vehicle?->notes) }}</textarea></label>
<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $vehicle?->is_active ?? true))> In uso</label>
