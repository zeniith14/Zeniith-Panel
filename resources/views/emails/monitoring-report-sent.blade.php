@php
    $brandColor = ($branding['primary_color'] ?? null) ?: '#113ea8';
    $summary = $report->pc_status_summary ?? [];
    // Fase 2 "Attività utenti disattivabile" (14/09/2026): la mail non
    // deve citare la sezione se il cliente l'ha disattivata dalla
    // configurazione - stessa chiave già usata dalla vista del report.
    $digitalActivityEnabled = ($sectionsConfig ?? null)['digital_activity'] ?? true;
    $metrics = [
        ['PC monitorati', $summary['total'] ?? 0, '#eef4ff', $brandColor],
        ['Normale', $summary['ok'] ?? 0, '#e9f8ef', '#0e5c36'],
        ['Buono', $summary['medium'] ?? 0, '#fff4d9', '#7a4d00'],
        ['Critico', $summary['critical'] ?? 0, '#ffe8e6', '#8f1b12'],
        ['Senza dati', $summary['nd'] ?? 0, '#eceef4', '#383d59'],
    ];
@endphp
<div lang="it" style="margin:0; padding:20px 8px; background:#f3f5f8; color:#172033; font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr><td align="center">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:600px; background:#ffffff; border:1px solid #dfe5ee; border-top:4px solid {{ $brandColor }}; border-radius:12px;">
    <tr><td style="padding:24px 20px 18px; border-bottom:1px solid #e8edf3;">
        <p style="margin:0 0 8px; color:{{ $brandColor }}; font-size:11px; font-weight:bold; letter-spacing:1px;">ZENIITH · BUSINESS INSIGHT</p>
        <h1 style="margin:0 0 8px; font-size:24px; line-height:1.25; color:#172033;">{{ ($branding['display_name'] ?? null) ?: $report->customer->name }}</h1>
        <p style="margin:0; font-size:13px; line-height:1.5; color:#526075;">{{ ucfirst($report->period_start->translatedFormat('F Y')) }} · Dal {{ $report->period_start->translatedFormat('j F') }} al {{ $report->period_end->translatedFormat('j F Y') }}</p>
    </td></tr>
    <tr><td style="padding:20px;">
        <p style="margin:0 0 20px; font-size:15px; line-height:1.65;">Il tuo Business Insight è pronto. In allegato trovi una lettura chiara dello stato delle postazioni, delle attività rilevate e dei controlli di sicurezza del periodo.</p>
        @if (! empty($summary['total']))
            <h2 style="margin:0 0 10px; font-size:16px; line-height:1.4;">Le postazioni, in sintesi</h2>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; table-layout:fixed;">
                <tr>
                @foreach ($metrics as [$label, $value, $background, $color])
                    <td width="20%" valign="top" style="width:20%; padding:0 2px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ $background }}" style="background:{{ $background }}; border-radius:8px;">
                            <tr><td align="center" style="padding:12px 2px 6px; color:{{ $color }}; font-size:23px; line-height:1.2; font-weight:bold;">{{ $value }}</td></tr>
                            <tr><td align="center" valign="top" height="32" style="height:32px; padding:0 2px 8px; color:{{ $color }}; font-size:11px; line-height:1.3;">{{ $label }}</td></tr>
                        </table>
                    </td>
                @endforeach
                </tr>
            </table>
            <p style="margin:12px 0 22px; color:#526075; font-size:13px; line-height:1.6;">
                @if (($summary['critical'] ?? 0) > 0)
                    Sono presenti postazioni in stato critico: nel report trovi i dettagli da verificare.
                @elseif (($summary['medium'] ?? 0) > 0 || ($summary['nd'] ?? 0) > 0)
                    Alcune postazioni richiedono una verifica o non hanno inviato dati nel periodo.
                @else
                    Le postazioni riepilogate risultano in stato normale.
                @endif
            </p>
        @endif
        <h2 style="margin:0 0 10px; font-size:16px; line-height:1.4;">Cosa trovi nel report</h2>
        <p style="margin:0 0 20px; color:#526075; font-size:14px; line-height:1.8;">
            • Stato delle postazioni monitorate<br>
            @if ($digitalActivityEnabled)
                • Attività digitale rilevata<br>
                • Anomalie e indicazioni operative<br>
            @endif
            • Controlli Safety Scanner<br>
            • Dettagli tecnici e tabelle di approfondimento<br>
            <span style="font-size:12px;">Le sezioni dipendono dai dati disponibili e dalla configurazione del report.</span>
        </p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eef4ff" style="background:#eef4ff; border:1px solid #dbe5f5; border-radius:8px;">
            <tr><td style="padding:16px;">
                <h2 style="margin:0 0 8px; color:#172033; font-size:16px; line-height:1.4;">Come aprire il report</h2>
                <p style="margin:0; color:#334155; font-size:14px; line-height:1.7;">1. Scarica l’allegato <strong>ZIP</strong>.<br>2. Estrai i file in una cartella.<br>3. Apri il file <strong>HTML</strong> con il tuo browser.</p>
                <p style="margin:10px 0 0; color:#526075; font-size:12px; line-height:1.6;">Non occorrono programmi aggiuntivi: dopo il download puoi consultarlo anche senza connessione a Internet.</p>
            </td></tr>
        </table>
    </td></tr>
    <tr><td style="padding:16px 20px; border-top:1px solid #e8edf3; color:#667085; font-size:12px; line-height:1.6;"><strong style="color:#334155;">Zeniith Panel</strong><br>La tua infrastruttura, più chiara ogni mese.</td></tr>
    {{-- Tutela sull'interpretazione dei dati (sprint tutele/tutorial V2,
         11/09/2026, sezione 1.4) - nota breve e discreta, non il testo
         completo della sezione finale del report. --}}
    <tr><td style="padding:0 20px 18px; color:#8892a6; font-size:11px; line-height:1.6; font-style:italic;">
        @if ($digitalActivityEnabled)
            Il report allegato contiene indicatori tecnici sullo stato delle postazioni, sulla copertura del monitoraggio e sui controlli di sicurezza. I dati di attività digitale devono essere interpretati come rilevazioni tecniche dei sistemi monitorati e non come misurazione diretta della produttività o della presenza del personale.
        @else
            Il report allegato contiene indicatori tecnici sullo stato delle postazioni, sulla copertura del monitoraggio e sui controlli di sicurezza.
        @endif
    </td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</div>
