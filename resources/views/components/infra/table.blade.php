@props(['headers'])

<div class="overflow-hidden border border-ink-200 bg-white">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[720px] text-left text-sm">
            <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    @foreach ($headers as $header)
                        <th class="px-4 py-3 {{ $loop->last && $header === 'Azioni' ? 'text-right' : '' }}">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                {{ $slot }}
            </tbody>
        </table>
    </div>
</div>
