<label class="block">Titolo<input name="title" required maxlength="200" value="{{ $lesson?->title }}" class="{{ $input }}"></label>
<label class="block">Testo (Markdown)<textarea name="body" rows="5" class="{{ $input }}">{{ $lesson?->body }}</textarea></label>
<label class="block">Link al video (https)<input type="url" name="video_url" maxlength="500" value="{{ $lesson?->video_url }}" class="{{ $input }}"></label>
<label class="block">Ordine<input type="number" min="0" name="position" required value="{{ $lesson?->position ?? $course->lessons->count() + 1 }}" class="{{ $input }}"></label>
