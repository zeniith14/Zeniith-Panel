<!DOCTYPE html>
<html lang="it">
<body style="font-family: sans-serif; font-size: 14px; color: #1f2937;">
    <p>Ciao {{ $person->name }},</p>
    <p>questi sono i tuoi turni della settimana dal {{ $monday->format('d/m') }} al {{ $monday->copy()->addDays(6)->format('d/m/Y') }}:</p>
    <ul>
        @foreach ($shifts as $shift)
            <li>{{ ucfirst($shift->starts_at->locale('it')->translatedFormat('l j F')) }}, {{ $shift->starts_at->format('H:i') }}-{{ $shift->ends_at->format('H:i') }}@if ($shift->note): {{ $shift->note }}@endif</li>
        @endforeach
    </ul>
</body>
</html>
