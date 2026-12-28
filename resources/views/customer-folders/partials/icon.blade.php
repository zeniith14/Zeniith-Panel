@php
    $extension = strtolower((string) ($extension ?? 'file'));
    $families = [
        'pdf' => ['#dc2626', '#fee2e2'], 'doc' => ['#2563eb', '#dbeafe'], 'docx' => ['#2563eb', '#dbeafe'],
        'xls' => ['#047857', '#d1fae5'], 'xlsx' => ['#047857', '#d1fae5'], 'csv' => ['#047857', '#d1fae5'],
        'ppt' => ['#ea580c', '#ffedd5'], 'pptx' => ['#ea580c', '#ffedd5'],
        'png' => ['#7c3aed', '#ede9fe'], 'jpg' => ['#7c3aed', '#ede9fe'], 'jpeg' => ['#7c3aed', '#ede9fe'],
        'gif' => ['#7c3aed', '#ede9fe'], 'webp' => ['#7c3aed', '#ede9fe'], 'svg' => ['#7c3aed', '#ede9fe'],
        'zip' => ['#a16207', '#fef3c7'], 'txt' => ['#475569', '#e2e8f0'], 'md' => ['#475569', '#e2e8f0'],
    ];
    [$foreground, $background] = $families[$extension] ?? ['#64748b', '#e2e8f0'];
@endphp

@if ($type === 'folder')
    <svg viewBox="0 0 48 40" class="h-12 w-14" aria-hidden="true">
        <path d="M2 7a4 4 0 0 1 4-4h11l4 5h21a4 4 0 0 1 4 4v22a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V7z" fill="#f59e0b"/>
        <path d="M2 15h44v19a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V15z" fill="#fbbf24"/>
    </svg>
@else
    <span class="relative inline-flex h-14 w-12 items-end justify-center">
        <svg viewBox="0 0 40 48" class="absolute inset-0 h-full w-full" aria-hidden="true">
            <path d="M4 2h20l12 12v30a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z" fill="{{ $background }}"/>
            <path d="M24 2v10a2 2 0 0 0 2 2h10" fill="none" stroke="{{ $foreground }}" stroke-width="1.5"/>
        </svg>
        <span class="relative mb-1 rounded px-1 py-0.5 text-[9px] font-bold uppercase leading-none text-white" style="background: {{ $foreground }}">
            {{ $extension ?: 'file' }}
        </span>
    </span>
@endif
