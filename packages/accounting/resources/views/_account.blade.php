<input name="code" required maxlength="20" value="{{ $account?->code }}" aria-label="Codice" placeholder="Codice" class="{{ $input }} max-w-24">
<input name="name" required maxlength="150" value="{{ $account?->name }}" aria-label="Nome del conto" placeholder="Nome" class="{{ $input }} max-w-xs">
<select name="type" aria-label="Tipo" class="{{ $input }} max-w-48">@foreach (\Modules\Accounting\Models\Account::TYPES as $key => $label)<option value="{{ $key }}" @selected($account?->type === $key)>{{ $label }}</option>@endforeach</select>
<label class="flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" @checked($account?->is_active ?? true)> Attivo</label>
