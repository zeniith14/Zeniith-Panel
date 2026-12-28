@extends('layouts.app')

@section('title', 'Gestione utenti')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="users-add-button"]', 'title' => 'Aggiungi persona al team', 'text' => "Nome, email e le azioni da dare - tutto in un'unica schermata, con l'anteprima di cosa quella persona vedrà mentre spunti. Riceve un'email per scegliere la propria password."],
            ['selector' => '[data-tour="users-table"]', 'title' => 'Chi è root, chi ha cosa', 'text' => 'Ogni utente con il suo stato: root (vede/fa tutto) oppure utente semplice con le azioni assegnate, che vedi nella colonna "Azioni assegnate".'],
            ['selector' => '[data-tour="users-manage-button"]', 'title' => 'Modificare un utente', 'text' => 'Apre un modale per decidere se questo utente è root, e quali azioni ha (può averne più di una insieme) - stessa anteprima live di prima.'],
            ['selector' => '[data-tour="users-manage-roles-link"]', 'title' => 'Creare nuove azioni', 'text' => 'Prima di poter assegnare un\'azione, devi crearla: da qui vai a "Azioni e permessi", dove decidi modulo per modulo cosa quell\'azione permette.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-light text-ink-800">Gestione utenti</h2>
            <p class="mt-1 text-sm text-ink-500">Decidi chi è root (vede/fa tutto) e quali azioni ha ogni altro utente.</p>
        </div>
        <div class="flex items-center gap-2">
            <a
                data-tour="users-manage-roles-link"
                href="{{ route('admin.roles.index') }}"
                class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3.5 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
            >
                <x-icon name="cog" class="h-4 w-4" />
                Gestisci le azioni
            </a>
            <button
                data-tour="users-add-button"
                type="button"
                @click="$dispatch('open-modal', 'add-team-member')"
                class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
            >
                <x-icon name="plus" class="h-4 w-4" />
                Aggiungi persona al team
            </button>
        </div>
    </div>

    @error('root')
        <div class="mb-4 rounded-xl bg-critical-50 px-4 py-3 text-sm font-medium text-critical-700">{{ $message }}</div>
    @enderror

    @error('user')
        <div class="mb-4 rounded-xl bg-critical-50 px-4 py-3 text-sm font-medium text-critical-700">{{ $message }}</div>
    @enderror

    <div data-tour="users-table" class="overflow-hidden border border-ink-200 bg-white">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <th class="px-5 py-3">Utente</th>
                        <th class="px-5 py-3">Email</th>
                        <th class="px-5 py-3">Ruolo</th>
                        <th class="px-5 py-3">Azioni assegnate</th>
                        <th class="px-5 py-3">Stato account</th>
                        <th class="px-5 py-3 text-right">Gestisci</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @foreach ($users as $user)
                        <tr class="hover:bg-brand-50/70">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-100 text-xs font-semibold text-brand-700">
                                        {{ strtoupper(substr($user->name, 0, 2)) }}
                                    </span>
                                    <span class="font-medium text-ink-900">{{ $user->name }}</span>
                                    @if ($user->id === auth()->id())
                                        <span class="rounded-full bg-ink-100 px-2 py-0.5 text-xs text-ink-500">tu</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3.5 text-ink-600">{{ $user->email }}</td>
                            <td class="px-5 py-3.5">
                                <span class="zn-badge {{ $user->isRoot() ? 'bg-brand-50 text-brand-700' : 'bg-ink-100 text-ink-600' }}">
                                    {{ $user->isRoot() ? 'Root' : 'Utente' }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap gap-1.5">
                                    @forelse ($user->roles as $azione)
                                        <span class="zn-badge bg-ink-100 text-ink-600">{{ $azione->name }}</span>
                                    @empty
                                        <span class="text-xs text-ink-400">{{ $user->isRoot() ? 'Non serve, è root' : 'Nessuna' }}</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                @if ($user->hasPendingInvite())
                                    <div class="flex items-center gap-2">
                                        <span class="zn-badge bg-warning-50 text-warning-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-warning-500"></span>
                                            Invito in attesa
                                        </span>
                                        <form method="POST" action="{{ route('admin.users.resend-invite', $user) }}">
                                            @csrf
                                            <button type="submit" class="text-xs font-medium text-brand-600 hover:underline">Rinvia</button>
                                        </form>
                                    </div>
                                @elseif ($user->hasVerifiedEmail())
                                    <span class="zn-badge bg-success-50 text-success-700">Attivo</span>
                                @else
                                    <span class="zn-badge bg-warning-50 text-warning-700">In attesa di conferma</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        data-tour="users-manage-button"
                                        type="button"
                                        @click="$dispatch('open-modal', 'edit-permissions-{{ $user->id }}')"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-3 py-1.5 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                    >
                                        <x-icon name="cog" class="h-3.5 w-3.5" />
                                        Modifica
                                    </button>

                                    @if ($user->id !== auth()->id())
                                        <form
                                            method="POST"
                                            action="{{ route('admin.users.destroy', $user) }}"
                                            onsubmit="return confirm('Eliminare definitivamente questo utente? L’operazione non può essere annullata.');"
                                        >
                                            @csrf
                                            @method('delete')
                                            <button
                                                type="submit"
                                                class="inline-flex items-center rounded-lg border border-critical-200 px-3 py-1.5 text-xs font-medium text-critical-600 transition hover:bg-critical-50"
                                            >
                                                Elimina
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- I modali stanno DELIBERATAMENTE fuori dalla tabella: un <div> (il
         componente <x-modal>) dentro <tbody> come fratello di <tr> è HTML
         non valido. Il browser lo "corregge" da solo spostandolo fuori dalla
         tabella (foster parenting), e questo mandava in confusione i click
         sul bottone "Modifica" - ogni bottone finiva per aprire il modale
         sbagliato in modo imprevedibile. --}}

    {{-- Flusso "Aggiungi persona al team": nome, email e azioni nella
         stessa schermata, con l'anteprima live di cosa quella persona
         vedrà - non più due pagine separate (registrazione autonoma +
         assegnazione azione a parte). La password la sceglie la persona
         invitata dal link che riceve via email. --}}
    <x-modal name="add-team-member" max-width="lg">
        <form method="POST" action="{{ route('admin.users.store') }}">
            @csrf

            <div class="border-b border-ink-100 px-6 py-5">
                <h3 class="text-base font-semibold text-ink-900">Aggiungi persona al team</h3>
                <p class="mt-1 text-xs text-ink-500">Riceverà un'email per scegliere la propria password e attivare l'account.</p>
            </div>

            <div class="max-h-[65vh] space-y-5 overflow-y-auto px-6 py-5">
                @if ($errors->any())
                    <div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                        <p class="font-semibold">Correggi i campi indicati:</p>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Nome e cognome</label>
                        <input
                            type="text" name="name" required maxlength="255"
                            placeholder="Es. Mario Rossi"
                            class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                        />
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Email</label>
                        <input
                            type="email" name="email" required maxlength="255"
                            placeholder="mario.rossi@esempio.it"
                            class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                        />
                    </div>
                </div>

                <x-permission-picker :azioni="$roles" :modules="$modules" />
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                <button
                    type="button"
                    @click="$dispatch('close-modal', 'add-team-member')"
                    class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    Annulla
                </button>
                <button
                    type="submit"
                    class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
                >
                    Invia invito
                </button>
            </div>
        </form>
    </x-modal>

    @foreach ($users as $user)
        <x-modal name="edit-permissions-{{ $user->id }}" max-width="lg">
            <form method="POST" action="{{ route('admin.users.update-role', $user) }}">
                @csrf
                @method('patch')

                <div class="border-b border-ink-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-ink-900">Permessi di {{ $user->name }}</h3>
                    <p class="mt-1 text-xs text-ink-500">{{ $user->email }}</p>
                </div>

                <div class="max-h-[60vh] space-y-5 overflow-y-auto px-6 py-5">
                    <x-permission-picker
                        :azioni="$roles"
                        :modules="$modules"
                        :selected-ids="$user->roles->pluck('id')->all()"
                        :is-root="$user->isRoot()"
                    />
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                    <button
                        type="button"
                        @click="$dispatch('close-modal', 'edit-permissions-{{ $user->id }}')"
                        class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                    >
                        Annulla
                    </button>
                    <button
                        type="submit"
                        class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
                    >
                        Salva
                    </button>
                </div>
            </form>
        </x-modal>
    @endforeach

@endsection
