<!DOCTYPE html>
<html lang="it">
<head><meta charset="UTF-8"></head>
<body style="font-family: sans-serif; color: #1e293b; line-height: 1.5;">
    <p>Gentile {{ $signer->name }},</p>
    <p>{{ $isReminder ? 'Le ricordiamo che è in attesa della sua firma' : 'Le è stata inviata una richiesta di firma per' }} il documento <strong>{{ $signatureRequest->title }}</strong> ({{ $signatureRequest->code }}).</p>
    @if ($signatureRequest->message)
        <p>{{ $signatureRequest->message }}</p>
    @endif
    <p>
        <a href="{{ $signingUrl }}" style="display:inline-block;padding:10px 18px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold;">
            Apri e firma il documento
        </a>
    </p>
    @if ($signatureRequest->expires_at)
        <p style="font-size:12px;color:#64748b;">Il link è valido fino al {{ $signatureRequest->expires_at->toDisplayTimezone()->format('d/m/Y H:i') }}.</p>
    @endif
</body>
</html>
