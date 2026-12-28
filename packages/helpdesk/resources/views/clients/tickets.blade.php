@can('tickets.view')
    <div x-show="tab === 'assistance'" x-cloak class="mb-4 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-ink-900">Ticket assistenza</h3>
                <p class="text-xs text-ink-500">{{ trans_choice('{0} Nessun ticket aperto|{1} 1 ticket aperto|[2,*] :count ticket aperti', $openCount) }}, {{ trans_choice('{0} nessuno chiuso|{1} 1 chiuso|[2,*] :count chiusi', $closedCount) }}</p>
            </div>
            <a href="{{ route('tickets.index', ['customer_id' => $customer->id]) }}" class="rounded-lg border border-ink-200 px-3 py-1.5 text-sm font-semibold text-ink-700 hover:bg-ink-50">Vedi tutti</a>
        </div>
        @if ($tickets->isNotEmpty())
            <ul class="mt-3 divide-y divide-ink-100 border-t border-ink-100">
                @foreach ($tickets as $ticket)
                    <li>
                        <a href="{{ route('tickets.show', $ticket) }}" class="flex items-baseline justify-between gap-3 py-2 text-sm hover:text-brand-700">
                            <span class="min-w-0 truncate"><span class="font-medium text-ink-900">{{ $ticket->title }}</span> <span class="text-xs text-ink-500">{{ $ticket->number }}</span></span>
                            <span class="shrink-0 text-xs text-ink-600">{{ $ticket->stage->name }}{{ $ticket->assignee ? ', '.$ticket->assignee->name : '' }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endcan
