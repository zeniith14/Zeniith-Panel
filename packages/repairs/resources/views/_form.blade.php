<label>Apparecchio<input name="device" required maxlength="200" value="{{ old('device', $repair?->device) }}" class="{{ $input }}"></label>
<label>Matricola<input name="serial" maxlength="100" value="{{ old('serial', $repair?->serial) }}" class="{{ $input }}"></label>
<label class="md:col-span-2">Guasto segnalato<textarea name="problem" rows="2" required class="{{ $input }}">{{ old('problem', $repair?->problem) }}</textarea></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="under_warranty" value="1" @checked(old('under_warranty', $repair?->under_warranty))> In garanzia</label>
