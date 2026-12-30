{{-- Partial condiviso tra admin/roles/create.blade.php e admin/roles/edit.blade.php.
     Va incluso con @include('admin.roles._form', ['role' => $role, 'modules' => $modules, 'selectedPermissions' => $selectedPermissions]) --}}
<div data-tour="role-form" class="rounded-2xl border border-ink-200 bg-white shadow-sm shadow-ink-900/5">
    <div class="border-b border-ink-100 px-6 py-5">
        <label class="mb-1.5 block text-sm font-medium text-ink-700">Nome del ruolo *</label>
        <input
            type="text" name="name" required
            value="{{ old('name', $role->name ?? '') }}"
            placeholder="Es. Tecnico, Project Manager, Contabilità"
            class="w-full max-w-md rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
        />
        @error('name')
            <p class="mt-1.5 text-xs text-critical-600">{{ $message }}</p>
        @enderror
    </div>

    <div class="divide-y divide-ink-100">
        @foreach ($modules as $moduleKey => $module)
            <div class="px-6 py-4">
                <p class="mb-2.5 text-sm font-semibold text-ink-900">{{ $module['label'] }}</p>
                <div class="flex flex-wrap gap-x-6 gap-y-2">
                    @foreach ($module['actions'] as $actionKey => $actionLabel)
                        @php $permissionName = "{$moduleKey}.{$actionKey}"; @endphp
                        <label class="flex items-center gap-2 text-sm text-ink-700">
                            <input
                                type="checkbox" name="permissions[]" value="{{ $permissionName }}"
                                @checked(in_array($permissionName, old('permissions', $selectedPermissions)))
                                class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                            />
                            {{ $actionLabel }}
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>

<div data-tour="role-form-save" class="mt-6 flex items-center gap-3">
    <button
        type="submit"
        class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700"
    >
        {{ isset($role) ? 'Salva modifiche' : 'Crea ruolo' }}
    </button>
    <a href="{{ route('admin.roles.index') }}" class="text-sm font-medium text-ink-500 hover:text-ink-800">Annulla</a>
</div>
