<?php

namespace Modules\Helpdesk\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Helpdesk\Models\Mailbox;
use Modules\Helpdesk\Models\SlaPolicy;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Models\TicketType;
use Modules\Helpdesk\Support\MailboxReader;
use Throwable;

/** Configurazione dell'assistenza: team, stati, tipologie e SLA. */
class SettingsController extends Controller
{
    public function index(): View
    {
        return view('helpdesk::settings.index', [
            'teams' => Team::query()->with('members', 'mailbox')->withCount('tickets')->orderBy('name')->get(),
            'stages' => Stage::query()->withCount('tickets')->orderBy('position')->orderBy('id')->get(),
            'types' => TicketType::query()->orderBy('name')->get(),
            'policies' => SlaPolicy::query()->get()->groupBy(fn (SlaPolicy $policy): string => (string) $policy->team_id),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            // Quanti voti di ogni tipo, per team, negli ultimi 90 giorni.
            'ratings' => Ticket::query()->where('rated_at', '>=', now()->subDays(90))
                ->groupBy('team_id', 'rating')->selectRaw('team_id, rating, count(*) as total')->toBase()->get()->groupBy('team_id'),
        ]);
    }

    public function storeTeam(Request $request): RedirectResponse
    {
        return $this->saveTeam($request, new Team);
    }

    public function updateTeam(Request $request, Team $team): RedirectResponse
    {
        return $this->saveTeam($request, $team);
    }

    public function destroyTeam(Team $team): RedirectResponse
    {
        if ($team->tickets()->exists()) {
            return $this->back('teams')->withErrors(['team' => "«{$team->name}» ha dei ticket: disattivalo invece di eliminarlo."]);
        }
        $team->delete();

        return $this->back('teams', 'Team eliminato.');
    }

    /** Collega la casella email di un team, dopo averne provato l'accesso. */
    public function updateMailbox(Request $request, Team $team, MailboxReader $reader): RedirectResponse
    {
        $mailbox = $team->mailbox ?? new Mailbox(['team_id' => $team->id]);

        $data = $request->validate([
            'address' => ['required', 'email', 'max:255', Rule::unique('helpdesk_mailboxes', 'address')->ignore($mailbox->id)],
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(array_keys(Mailbox::ENCRYPTIONS))],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'address.email' => 'L’indirizzo della casella non è valido.',
            'address.unique' => 'Questa casella è già collegata a un altro team.',
            'host.regex' => 'Scrivi solo il nome del server, ad esempio imap.example.com.',
        ]);
        // Letta anche dalle Comunicazioni farebbe nascere doppioni.
        if (Schema::hasTable('communication_mailboxes') && DB::table('communication_mailboxes')->whereRaw('lower(address) = ?', [mb_strtolower($data['address'])])->exists()) {
            return $this->back('mailbox')->withErrors(['mailbox' => 'Questa casella è già letta dalle Comunicazioni.'])->withInput($request->except('password'));
        }
        $password = $data['password'] ?? null;
        unset($data['password']);

        $mailbox->fill([...$data, 'is_active' => $request->boolean('is_active')]);
        $moved = $mailbox->isDirty(['host', 'port', 'encryption', 'username']);

        // La password salvata non si manda mai a un server o un utente diverso.
        if ($password === null && $moved) {
            return $this->back('mailbox')->withErrors(['mailbox' => 'Scrivi la password della casella.'])->withInput($request->except('password'));
        }
        if ($password !== null) {
            $mailbox->password = $password;
        }

        if ($moved || $password !== null) {
            $position = $moved ? null : $mailbox->only(['uid_validity', 'last_uid']);
            try {
                $reader->start($mailbox);
            } catch (Throwable $exception) {
                return $this->back('mailbox')->withErrors(['mailbox' => 'Accesso alla casella non riuscito: '.mb_strimwidth($exception->getMessage(), 0, 200, '…')])
                    ->withInput($request->except('password'));
            }
            // Cambiando solo la password si riprende da dove si era arrivati.
            $mailbox->fill($position ?? []);
        }
        $mailbox->save();

        return $this->back('mailbox', 'Casella collegata: da ora le nuove email diventano ticket.');
    }

    public function destroyMailbox(Team $team): RedirectResponse
    {
        $team->mailbox?->delete();

        return $this->back('mailbox', 'Casella scollegata. Le email restano dove sono.');
    }

    public function storeStage(Request $request): RedirectResponse
    {
        Stage::query()->create([...$this->stageData($request), 'position' => (int) Stage::query()->max('position') + 1]);

        return $this->back('stages', 'Stato aggiunto.');
    }

    public function updateStage(Request $request, Stage $stage): RedirectResponse
    {
        $data = $this->stageData($request, $stage);

        // Cambiare categoria sotto a dei ticket falserebbe le loro scadenze.
        if ($data['category'] !== $stage->category && ($stage->tickets()->exists() || $this->isLastOfItsKind($stage))) {
            return $this->back('stages')->withErrors(['stage' => "Il significato di «{$stage->name}» non si può cambiare: contiene ticket oppure è l'unico stato di quel tipo."]);
        }
        $stage->update($data);

        return $this->back('stages', 'Stato salvato.');
    }

    /** Scambia lo stato con quello che lo precede o lo segue. */
    public function moveStage(Request $request, Stage $stage): RedirectResponse
    {
        $up = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'] === 'up';

        DB::transaction(function () use ($stage, $up): void {
            $ids = Stage::query()->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $from = array_search($stage->id, $ids, true);
            $to = $from + ($up ? -1 : 1);
            if (! isset($ids[$to])) {
                return;
            }
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            foreach ($ids as $position => $id) {
                Stage::query()->whereKey($id)->update(['position' => $position]);
            }
        });

        return $this->back('stages', 'Ordine degli stati aggiornato.');
    }

    public function destroyStage(Stage $stage): RedirectResponse
    {
        if ($stage->tickets()->exists() || $this->isLastOfItsKind($stage)) {
            return $this->back('stages')->withErrors(['stage' => "«{$stage->name}» non si può eliminare: contiene ticket oppure è l'unico stato di quel tipo."]);
        }
        $stage->delete();

        return $this->back('stages', 'Stato eliminato.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        TicketType::query()->create($request->validate(['name' => ['required', 'string', 'max:60', 'unique:helpdesk_ticket_types,name']], $this->messages()));

        return $this->back('types', 'Tipologia aggiunta.');
    }

    public function updateType(Request $request, TicketType $type): RedirectResponse
    {
        $type->update($request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('helpdesk_ticket_types', 'name')->ignore($type)]], $this->messages()));

        return $this->back('types', 'Tipologia salvata.');
    }

    public function destroyType(TicketType $type): RedirectResponse
    {
        $type->delete();

        return $this->back('types', 'Tipologia eliminata.');
    }

    /** Salva i tempi di un team, o quelli generali. Una riga vuota toglie la regola. */
    public function updateSla(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'team_id' => ['nullable', 'integer', 'exists:helpdesk_teams,id'],
            'policies' => ['required', 'array:'.implode(',', array_keys(Ticket::PRIORITIES))],
            'policies.*.first_response' => ['nullable', 'numeric', 'min:0.25', 'max:1000', 'required_with:policies.*.resolution'],
            'policies.*.resolution' => ['nullable', 'numeric', 'min:0.25', 'max:1000', 'required_with:policies.*.first_response'],
        ], ['policies.*' => 'Per ogni priorità indica entrambi i tempi, tra 0,25 e 1000 ore, oppure lasciali vuoti.']);

        DB::transaction(function () use ($data): void {
            foreach ($data['policies'] as $priority => $times) {
                $key = ['team_id' => $data['team_id'] ?? null, 'priority' => $priority];
                if (blank($times['first_response'] ?? null)) {
                    SlaPolicy::query()->where($key)->delete();

                    continue;
                }
                SlaPolicy::query()->updateOrCreate($key, [
                    'first_response_minutes' => (int) round((float) $times['first_response'] * 60),
                    'resolution_minutes' => (int) round((float) $times['resolution'] * 60),
                ]);
            }
        });

        return $this->back('sla', 'SLA salvata. Vale per i nuovi ticket e per quelli a cui cambi priorità o team.');
    }

    private function saveTeam(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('helpdesk_teams', 'name')->ignore($team)],
            'assignment_method' => ['required', Rule::in(array_keys(Team::ASSIGNMENT_METHODS))],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
            'work_start' => ['required', 'date_format:H:i'],
            'work_end' => ['required', 'date_format:H:i', 'after:work_start'],
            'is_active' => ['sometimes', 'boolean'],
            'portal_enabled' => ['sometimes', 'boolean'],
            'auto_close_days' => ['nullable', 'integer', 'between:1,365'],
            'members' => ['array'],
            'members.*' => ['integer', 'exists:users,id'],
        ], $this->messages());

        DB::transaction(function () use ($request, $team, $data): void {
            $team->fill([
                ...collect($data)->except('members', 'is_active')->all(),
                'working_days' => array_map(intval(...), $data['working_days']),
                'is_active' => $request->boolean('is_active'),
                'portal_enabled' => $request->boolean('portal_enabled'),
                'auto_close_days' => $data['auto_close_days'] ?? null,
            ])->save();
            $team->members()->sync($data['members'] ?? []);
        });

        return $this->back('teams', 'Team salvato.');
    }

    /** @return array<string, mixed> */
    private function stageData(Request $request, ?Stage $stage = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('helpdesk_stages', 'name')->ignore($stage)],
            'category' => ['required', Rule::in(array_keys(Stage::CATEGORIES))],
        ], $this->messages());
    }

    /** Il pannello ha sempre bisogno di uno stato in cui aprire e di uno in cui risolvere. */
    private function isLastOfItsKind(Stage $stage): bool
    {
        return in_array($stage->category, ['open', 'done'], true)
            && Stage::query()->where('category', $stage->category)->whereKeyNot($stage->id)->doesntExist();
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'name.required' => 'Scrivi un nome.',
            'name.unique' => 'Questo nome è già usato.',
            'working_days.required' => 'Scegli almeno un giorno di lavoro.',
            'work_end.after' => 'La fine dell’orario deve essere successiva all’inizio.',
        ];
    }

    private function back(string $section, ?string $status = null): RedirectResponse
    {
        $response = redirect()->to(route('settings.helpdesk.index').'#'.$section);

        return $status === null ? $response : $response->with('status', $status);
    }
}
