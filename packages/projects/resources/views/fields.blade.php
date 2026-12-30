@php $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
<label class="text-sm">Nome<input name="name" required maxlength="150" value="{{ old('name', $project?->name) }}" class="{{ $input }}"></label>
<label class="text-sm">Stato
    <select name="status" class="{{ $input }}">
        @foreach (\Modules\Projects\Models\Project::STATUSES as $value => $label)<option value="{{ $value }}" @selected(old('status', $project?->status ?? 'planned') === $value)>{{ $label }}</option>@endforeach
    </select>
</label>
<label class="text-sm">Cliente
    <select name="customer_id" class="{{ $input }}">
        <option value="">Interno</option>
        @foreach ($customers as $customer)<option value="{{ $customer->id }}" @selected((int) old('customer_id', $project?->customer_id ?? request('customer_id')) === $customer->id)>{{ $customer->name }}</option>@endforeach
    </select>
</label>
<label class="text-sm">Responsabile
    <select name="manager_id" class="{{ $input }}">
        <option value="">Nessuno</option>
        @foreach ($users as $user)<option value="{{ $user->id }}" @selected((int) old('manager_id', $project?->manager_id) === $user->id)>{{ $user->name }}</option>@endforeach
    </select>
</label>
<label class="text-sm">Inizio<input type="date" name="start_date" value="{{ old('start_date', $project?->start_date?->toDateString()) }}" class="{{ $input }}"></label>
<label class="text-sm">Consegna<input type="date" name="due_date" value="{{ old('due_date', $project?->due_date?->toDateString()) }}" class="{{ $input }}"></label>
<label class="text-sm">Ordine o contratto (numero)<input name="document_number" maxlength="100" value="{{ old('document_number', $project?->document?->number) }}" placeholder="ORD-..., CTR-..." class="{{ $input }}"></label>
<label class="text-sm">Prezzo orario (IVA esclusa)<input type="number" step="0.01" min="0" name="hourly_rate" value="{{ old('hourly_rate', $project?->hourly_rate) }}" class="{{ $input }}"></label>
<label class="text-sm md:col-span-2">Descrizione<textarea name="description" rows="2" maxlength="5000" class="{{ $input }}">{{ old('description', $project?->description) }}</textarea></label>
