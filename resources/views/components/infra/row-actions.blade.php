@props(['edit' => null, 'delete' => null, 'confirm' => 'Confermi l\'eliminazione?'])

@can('network.manage')
    <div class="flex flex-wrap items-center justify-end gap-2">
        {{ $slot }}
        @if ($edit)
            <a href="{{ $edit }}" title="Modifica" aria-label="Modifica" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-blue-500 text-white transition hover:brightness-110"><x-icon name="edit" class="h-4 w-4" /></a>
        @endif
        @if ($delete)
            <form method="POST" action="{{ $delete }}" onsubmit="return confirm(@js($confirm))">
                @csrf @method('DELETE')
                <button title="Elimina" aria-label="Elimina" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-critical-500 text-white transition hover:brightness-110"><x-icon name="x" class="h-4 w-4" /></button>
            </form>
        @endif
    </div>
@endcan
