@php
    $link = \Modules\Sales\Models\AcceptanceLink::query()->where('document_version_id', $version->id)
        ->orderByRaw('case when decided_at is null then 1 else 0 end')->latest('id')->first();
    $canAsk = $version->status === \App\Enums\DocumentVersionStatus::Active
        && in_array($document->type, ['quote', 'contract'], true) && $link?->decided_at === null;
@endphp
@if ($link)
    <span class="text-xs text-ink-500">{{ $link->stateLabel() }}</span>
    @if ($link->decided_at === null && $link->revoked_at === null)
        @can('sales_links.revoke')
            <form method="POST" action="{{ route('sales.links.destroy', $link) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Revoca link</button></form>
        @endcan
    @endif
@endif
@if ($canAsk)
    @can('sales_links.create')
        <form method="POST" action="{{ route('sales.links.store', $version) }}" class="flex items-center gap-1">
            @csrf
            <button class="text-xs font-medium text-brand-600">Link di accettazione</button>
            <input type="number" name="days" value="30" min="1" max="90" aria-label="Giorni di validità del link" class="w-14 rounded border border-ink-200 px-1 py-0.5 text-xs">
            <span class="text-xs text-ink-500">giorni</span>
        </form>
    @endcan
@endif
