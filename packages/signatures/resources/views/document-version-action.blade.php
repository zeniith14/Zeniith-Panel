@can('signatures.create')
    <a
        href="{{ route('signatures.create', ['document_id' => $document->id, 'version_id' => $version->id]) }}"
        class="text-xs font-medium text-brand-600 hover:underline"
    >Richiedi firma</a>
@endcan
