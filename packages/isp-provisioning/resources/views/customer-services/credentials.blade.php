@extends('layouts.app')
@section('title', 'Credenziali PPPoE')
@section('content')
    <a href="{{ route('customer-services.index', [$customer, $site]) }}" class="text-sm font-medium text-brand-600">← Servizi sede</a>
    <div class="mt-5 max-w-xl rounded-2xl border border-ink-200 bg-white p-6 shadow-sm"><h2 class="text-xl font-light text-ink-800">Credenziali PPPoE</h2><p class="mt-1 text-sm text-ink-500">{{ $assignment->label ?? $assignment->service_type }}</p>
        @if(session('pppoe_credentials'))<div class="mt-4 rounded-xl bg-warning-50 p-4 text-sm">Nuove credenziali — copiale ora: <code>{{ session('pppoe_credentials.username') }}</code> / <code>{{ session('pppoe_credentials.password') }}</code></div>@else <dl class="mt-5 text-sm"><dt class="text-ink-500">Username</dt><dd class="font-mono font-semibold">{{ $assignment->ipAssignment->pppoe_username }}</dd><dt class="mt-3 text-ink-500">Password</dt><dd>Per sicurezza la password è mostrata soltanto dopo creazione o rotazione.</dd></dl>@endif
        @can('services.credentials_manage')<form method="POST" action="{{ route('customer-services.credentials.rotate', [$customer, $site, $assignment]) }}" class="mt-5">@csrf<button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Ruota password e username</button></form>@endcan
    </div>
@endsection
