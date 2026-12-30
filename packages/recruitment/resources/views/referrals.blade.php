@extends('layouts.app')

@section('title', 'Segnala un candidato')

@section('content')
    @php $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('referrals.store') }}" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-4 text-sm md:grid-cols-2">
            @csrf
            <label>Posizione<select name="job_position_id" required class="{{ $input }}">@foreach ($positions as $position)<option value="{{ $position->id }}">{{ $position->title }}</option>@endforeach</select></label>
            <label>Nome e cognome<input name="name" required maxlength="150" value="{{ old('name') }}" class="{{ $input }}"></label>
            <label>Email<input type="email" name="email" required value="{{ old('email') }}" class="{{ $input }}"></label>
            <label>Perché la consigli<input name="message" maxlength="3000" value="{{ old('message') }}" class="{{ $input }}"></label>
            <label class="flex items-start gap-2 md:col-span-2"><input type="checkbox" name="consent" value="1" required class="mt-1"> La persona sa di questa segnalazione ed è d’accordo.</label>
            <div><button class="rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white" @disabled($positions->isEmpty())>Segnala</button></div>
        </form>
        <ul class="divide-y divide-ink-100 rounded-2xl border border-ink-200 bg-white px-4 text-sm">
            @forelse ($applications as $application)
                <li class="flex gap-3 py-2"><span class="mr-auto">{{ $application->name }} · {{ $application->position->title }}</span><span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Recruitment\Models\JobApplication::STAGES[$application->stage] }}</span></li>
            @empty
                <li class="py-4 text-center text-ink-500">Non hai ancora segnalato nessuno.</li>
            @endforelse
        </ul>
    </div>
@endsection
