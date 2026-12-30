<!DOCTYPE html>
<html lang="it">
<head><meta charset="UTF-8"></head>
<body style="font-family: sans-serif; color: #1e293b; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div>{!! $renderedBody !!}</div>

    @if ($ctaUrl)
        <p style="margin: 24px 0;">
            <a href="{{ $ctaUrl }}" style="display:inline-block;padding:11px 20px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold;">
                {{ $campaign->cta_label ?: 'Scopri di più' }}
            </a>
        </p>
    @endif

    @if ($unsubscribeUrl)
        <hr style="border:none;border-top:1px solid #e2e8f0;margin-top:32px;" />
        <p style="font-size:11px;color:#64748b;">
            Ricevi questa comunicazione perché sei iscritto alla lista "{{ $campaign->list->name }}".
            <a href="{{ $unsubscribeUrl }}" style="color:#64748b;">Disiscriviti in qualsiasi momento</a>.
        </p>
    @endif

    @if ($openPixelUrl)
        <img src="{{ $openPixelUrl }}" alt="" width="1" height="1" style="display:block;border:0;" />
    @endif
</body>
</html>
