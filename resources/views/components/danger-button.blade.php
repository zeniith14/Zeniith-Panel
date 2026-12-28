<button {{ $attributes->merge([
    'type' => 'submit',
    'class' => 'inline-flex items-center justify-center gap-2 rounded-xl bg-critical-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-critical-600/25 transition hover:bg-critical-700 active:scale-[0.98] disabled:opacity-25',
]) }}>
    {{ $slot }}
</button>
