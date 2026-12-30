{{-- $team: il team da modificare, oppure null per uno nuovo. --}}
@php
    $days = $team?->working_days ?? [1, 2, 3, 4, 5];
    $members = $team?->members->modelKeys() ?? [];
@endphp
<form method="POST" action="{{ $team ? route('settings.helpdesk.teams.update', $team) : route('settings.helpdesk.teams.store') }}" class="grid gap-4 sm:grid-cols-2">
    @csrf
    @if ($team)
        @method('PUT')
    @endif
    <label class="block">
        <span class="{{ $labelClass }}">Nome</span>
        <input name="name" required maxlength="100" value="{{ $team?->name }}" class="{{ $inputClass }}">
    </label>
    <label class="block">
        <span class="{{ $labelClass }}">A chi vanno i nuovi ticket</span>
        <select name="assignment_method" class="{{ $inputClass }}">
            @foreach (\Modules\Helpdesk\Models\Team::ASSIGNMENT_METHODS as $id => $label)
                <option value="{{ $id }}" @selected($team?->assignment_method === $id)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <fieldset>
        <legend class="{{ $labelClass }}">Giorni di lavoro</legend>
        <div class="flex flex-wrap gap-x-3 gap-y-1 pt-1 text-sm text-ink-800">
            @foreach ([1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Gio', 5 => 'Ven', 6 => 'Sab', 7 => 'Dom'] as $day => $label)
                <label class="flex items-center gap-1"><input type="checkbox" name="working_days[]" value="{{ $day }}" @checked(in_array($day, $days, true))> {{ $label }}</label>
            @endforeach
        </div>
    </fieldset>
    <div class="grid grid-cols-2 gap-3">
        <label class="block"><span class="{{ $labelClass }}">Dalle</span><input type="time" name="work_start" required value="{{ $team?->work_start ?? '09:00' }}" class="{{ $inputClass }}"></label>
        <label class="block"><span class="{{ $labelClass }}">Alle</span><input type="time" name="work_end" required value="{{ $team?->work_end ?? '18:00' }}" class="{{ $inputClass }}"></label>
    </div>
    <fieldset class="sm:col-span-2">
        <legend class="{{ $labelClass }}">Componenti</legend>
        <div class="flex max-h-40 flex-wrap gap-x-4 gap-y-1 overflow-y-auto pt-1 text-sm text-ink-800">
            @foreach ($users as $user)
                <label class="flex items-center gap-1.5"><input type="checkbox" name="members[]" value="{{ $user->id }}" @checked(in_array($user->id, $members, true))> {{ $user->name }}</label>
            @endforeach
        </div>
    </fieldset>
    <label class="block sm:col-span-2">
        <span class="{{ $labelClass }}">Chiudi da solo dopo quanti giorni di silenzio del cliente (vuoto = mai)</span>
        <input type="number" name="auto_close_days" min="1" max="365" value="{{ $team?->auto_close_days }}" class="{{ $inputClass }}">
    </label>
    <div class="flex items-center justify-between gap-3 sm:col-span-2">
        <label class="flex items-center gap-1.5 text-sm text-ink-800"><input type="checkbox" name="is_active" value="1" @checked($team?->is_active ?? true)> Attivo</label>
        <label class="flex items-center gap-1.5 text-sm text-ink-800"><input type="checkbox" name="portal_enabled" value="1" @checked($team?->portal_enabled)> Portale clienti e voto</label>
        <button class="{{ $primaryClass }}">{{ $team ? 'Salva team' : 'Crea team' }}</button>
    </div>
</form>
