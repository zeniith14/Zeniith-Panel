@if ($link === null || ($link->synced_at === null && $link->removed_at === null))
    <span class="zn-badge bg-warning-50 text-warning-700">Mai sincronizzato</span>
@elseif ($link->removed_at !== null)
    <span class="zn-badge bg-ink-100 text-ink-500" title="{{ $link->removed_at->format('d/m/Y H:i') }}">Escluso</span>
@else
    <span class="zn-badge bg-success-50 text-success-700" title="{{ $link->synced_at->format('d/m/Y H:i') }}">Sincronizzato</span>
@endif
