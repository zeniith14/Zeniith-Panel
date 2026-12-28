@can('tickets.view')
    @if ($tickets->isNotEmpty())
        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Ticket collegati</h3>
            <ul class="mt-2 divide-y divide-ink-100">
                @foreach ($tickets as $ticket)
                    <li>
                        <a href="{{ route('tickets.show', $ticket) }}" class="flex items-baseline justify-between gap-3 py-2 text-sm hover:text-brand-700">
                            <span class="min-w-0 truncate"><span class="font-medium text-ink-900">{{ $ticket->title }}</span> <span class="text-xs text-ink-500">{{ $ticket->number }}</span></span>
                            <span class="shrink-0 text-xs text-ink-600">{{ $ticket->stage->name }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endcan
