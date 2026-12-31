@php
    // Solo i messaggi della demo sono scritti per chi legge: gli altri sono tecnici.
    $demo = str_starts_with($exception->getMessage(), 'Demo:');
@endphp

<x-error-page
    code="403"
    :title="$demo ? 'Nella demo non si può' : 'Accesso non consentito'"
    :message="$demo ? Str::ucfirst(Str::after($exception->getMessage(), 'Demo: ')).' Il resto del pannello si può provare.' : 'Non hai il permesso di aprire questa pagina o di fare questa azione.'"
/>
