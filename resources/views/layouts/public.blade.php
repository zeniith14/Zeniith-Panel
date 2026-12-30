<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-ink-100 p-4 text-ink-800">
    <main class="mx-auto mt-6 max-w-lg space-y-4 text-sm">
        <h1 class="text-lg font-semibold text-ink-900">@yield('title')</h1>
        @if (session('status'))<p role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-success-800">{{ session('status') }}</p>@endif
        @if ($errors->any())<p role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-danger-800">{{ $errors->first() }}</p>@endif
        @yield('content')
    </main>
</body>
</html>
