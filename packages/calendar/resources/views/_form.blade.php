<label>Titolo<input name="title" required maxlength="200" value="{{ $event?->title }}" class="{{ $input }}"></label>
<label>Dove<input name="location" maxlength="200" value="{{ $event?->location }}" class="{{ $input }}"></label>
<label>Inizio<input type="datetime-local" name="starts_at" required value="{{ $event?->starts_at->format('Y-m-d\TH:i') }}" class="{{ $input }}"></label>
<label>Fine<input type="datetime-local" name="ends_at" required value="{{ $event?->ends_at->format('Y-m-d\TH:i') }}" class="{{ $input }}"></label>
<label>Invitati<select name="guests[]" multiple class="{{ $input }}">@foreach ($users as $user)<option value="{{ $user->id }}" @selected($event?->guests->contains('id', $user->id))>{{ $user->name }}</option>@endforeach</select></label>
<label>Note<textarea name="notes" rows="2" class="{{ $input }}">{{ $event?->notes }}</textarea></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_private" value="1" @checked($event?->is_private)> Privato (gli altri vedono solo che sei occupato)</label>
