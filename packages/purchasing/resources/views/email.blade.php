<!DOCTYPE html>
<html lang="it">
<body style="font-family: sans-serif; font-size: 14px; color: #1f2937;">
    <p>Buongiorno,</p>
    <p>in allegato il nostro ordine <strong>{{ $order->number }}</strong>.</p>
    @if ($note)<p>{{ $note }}</p>@endif
    <p>Cordiali saluti,<br>{{ $company }}</p>
</body>
</html>
