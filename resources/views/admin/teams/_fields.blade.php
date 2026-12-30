@php($prefix = $team?->id ?? 'new')
<div class="grid gap-3 sm:grid-cols-2">
    <label class="text-xs font-medium text-ink-600">Nome
        <input type="text" name="name" value="{{ $team?->name }}" required maxlength="100" class="mt-1 w-full rounded-xl border border-ink-200 p-2.5 text-sm text-ink-800">
    </label>
    <label class="text-xs font-medium text-ink-600">Responsabile
        <select name="leader_id" class="mt-1 w-full rounded-xl border border-ink-200 p-2.5 text-sm text-ink-800">
            <option value="">Nessuno</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected($team?->leader_id === $user->id)>{{ $user->name }}</option>
            @endforeach
        </select>
    </label>
</div>
<fieldset class="mt-3">
    <legend class="text-xs font-medium text-ink-600">Persone</legend>
    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1.5">
        @foreach ($users as $user)
            <label class="inline-flex items-center gap-1.5 text-sm text-ink-800" for="member-{{ $prefix }}-{{ $user->id }}">
                <input id="member-{{ $prefix }}-{{ $user->id }}" type="checkbox" name="members[]" value="{{ $user->id }}" @checked($team?->members->contains('id', $user->id))>
                {{ $user->name }}
            </label>
        @endforeach
    </div>
</fieldset>
