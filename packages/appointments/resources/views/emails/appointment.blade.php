<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"></head>
<body style="font-family: sans-serif; font-size: 14px; color: #1f2937; line-height: 1.6;">
    <p>{{ $title }}: «{{ $appointment->type->name }}» del {{ $appointment->starts_at->format('d/m/Y') }} alle {{ $appointment->starts_at->format('H:i') }}.</p>
    @if ($appointment->type->location)<p>Dove: {{ $appointment->type->location }}</p>@endif
    @if ($forStaff)
        <p>Con: {{ $appointment->contact_name }}@if ($appointment->contact_phone) · {{ $appointment->contact_phone }}@endif @if ($appointment->contact_email) · {{ $appointment->contact_email }}@endif</p>
        @if ($appointment->notes)<p>{{ $appointment->notes }}</p>@endif
    @endif
    @if ($manageUrl)<p><a href="{{ $manageUrl }}">Vedi, sposta o annulla l’appuntamento</a></p>@endif
    <p>{{ config('app.name') }}</p>
</body>
</html>
