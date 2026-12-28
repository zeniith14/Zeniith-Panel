@props(['name', 'action', 'title', 'button', 'method' => 'POST', 'danger' => false])

<x-modal :name="$name" max-width="md">
    <form method="POST" action="{{ $action }}">
        @csrf
        @method($method)
        <div class="border-b border-ink-100 px-6 py-5">
            <h3 class="text-base font-semibold text-ink-900">{{ $title }}</h3>
        </div>
        <div class="space-y-3 px-6 py-5 text-sm text-ink-600">{{ $slot }}</div>
        <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
            <button type="button" @click="$dispatch('close-modal', '{{ $name }}')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50">Torna indietro</button>
            <button type="submit" class="rounded-xl px-4 py-2 text-sm font-semibold text-white transition {{ $danger ? 'bg-critical-600 hover:bg-critical-700' : 'bg-brand-600 hover:bg-brand-700' }}">{{ $button }}</button>
        </div>
    </form>
</x-modal>
