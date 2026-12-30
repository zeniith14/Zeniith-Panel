<div class="grid gap-2 md:grid-cols-2">
    <label>Tipo<select name="kind" class="{{ $input }}"><option value="page" @selected($page?->kind !== 'post')>Pagina</option><option value="post" @selected($page?->kind === 'post')>Articolo del blog</option></select></label>
    <label>Titolo<input name="title" required maxlength="200" value="{{ $page?->title }}" class="{{ $input }}"></label>
</div>
<label class="block">Riassunto<input name="summary" maxlength="300" value="{{ $page?->summary }}" class="{{ $input }}"></label>
<label class="block">Testo (Markdown)<textarea name="body" rows="8" class="{{ $input }}">{{ $page?->body }}</textarea></label>
<div class="flex flex-wrap gap-4">
    <label class="flex items-center gap-1.5"><input type="checkbox" name="is_published" value="1" @checked($page?->is_published)> Pubblicata</label>
    <label class="flex items-center gap-1.5"><input type="checkbox" name="in_menu" value="1" @checked($page?->in_menu)> Nel menu del sito</label>
</div>
