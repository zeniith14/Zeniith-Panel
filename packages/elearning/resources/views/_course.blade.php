<label class="block">Titolo<input name="title" required maxlength="200" value="{{ $course?->title }}" class="{{ $input }}"></label>
<label class="block">Di cosa parla<input name="summary" maxlength="500" value="{{ $course?->summary }}" class="{{ $input }}"></label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_published" value="1" @checked($course?->is_published)> Pubblicato</label>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_public" value="1" @checked($course?->is_public)> Visibile anche senza account</label>
