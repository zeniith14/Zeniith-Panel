<?php

namespace Modules\Helpdesk\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Helpdesk\Http\Requests\MessageRequest;
use Modules\Helpdesk\Mail\PortalLinkMail;
use Modules\Helpdesk\Models\Attachment;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Support\Portal;
use Modules\Helpdesk\Support\TicketService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Il portale del cliente. Mostra solo la conversazione: note interne,
 * cronologia e descrizione scritta dagli operatori restano nel pannello.
 */
class PortalController extends Controller
{
    private const VISIBLE_KINDS = ['reply', 'customer'];

    public function __construct(private readonly TicketService $tickets) {}

    public function access(): View
    {
        abort_unless(Portal::available(), 404);

        return view('helpdesk::portal.access');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        abort_unless(Portal::available(), 404);
        $email = mb_strtolower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);

        // Stessa risposta in ogni caso: non si scopre chi è cliente. Il limite
        // per indirizzo evita di riempire la casella di qualcun altro.
        if (Portal::canEnter($email)) {
            RateLimiter::attempt("helpdesk-portal:{$email}", 3, fn () => Mail::to($email)->queue(new PortalLinkMail(
                'Le tue richieste di assistenza',
                'Da questo link vedi le tue richieste. Vale due ore.',
                Portal::signed('portal.list', ['email' => $email]),
                'Apri le mie richieste',
            )), 3600);
        }

        return back()->with('status', 'Se ci sono richieste con questo indirizzo, ti abbiamo mandato un link.');
    }

    public function index(Request $request): View
    {
        $email = (string) $request->query('email');

        return view('helpdesk::portal.list', [
            'tickets' => Portal::ticketsFor($email)->with('stage', 'team')->latest('updated_at')->limit(100)->get(),
            'storeUrl' => Portal::canEnter($email) ? Portal::signed('portal.store', ['email' => $email]) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $email = (string) $request->query('email');
        abort_unless(Portal::canEnter($email), 404);

        $data = $request->validate($this->messageRules() + ['title' => ['required', 'string', 'max:200']], $this->messageMessages());
        $known = Portal::ticketsFor($email)->latest('id')->first();
        $customer = $known === null ? Portal::customerFor($email) : null;

        $ticket = $this->tickets->open([
            'title' => $data['title'],
            'channel' => 'portal',
            'team_id' => Team::query()->where('portal_enabled', true)->where('is_active', true)->orderBy('id')->value('id') ?? $known?->team_id,
            'customer_id' => $known?->customer_id ?? $customer?->id,
            'contact_name' => $known?->contact_name ?? $customer?->name,
            'contact_email' => $email,
            'contact_phone' => $known?->contact_phone ?? $customer?->phone,
        ]);
        $this->tickets->addMessage($ticket, null, 'customer', $data['body'], files: $this->files($request));

        return redirect()->to(Portal::ticketUrl($ticket))->with('status', 'Richiesta inviata.');
    }

    public function show(Ticket $ticket): View
    {
        abort_unless(Portal::allows($ticket), 404);

        return view('helpdesk::portal.ticket', [
            'ticket' => $ticket->load('stage'),
            'messages' => $ticket->messages()->whereIn('kind', self::VISIBLE_KINDS)->with('attachments', 'user:id,name')->orderBy('id')->get(),
            'replyUrl' => Portal::signed('portal.reply', ['ticket' => $ticket->id]),
            'rateUrl' => Portal::signed('portal.rate', ['ticket' => $ticket->id]),
            'listUrl' => Portal::signed('portal.list', ['email' => mb_strtolower($ticket->contact_email)]),
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless(Portal::allows($ticket), 404);
        $data = $request->validate($this->messageRules(), $this->messageMessages());

        $this->tickets->addMessage($ticket, null, 'customer', $data['body'], files: $this->files($request));

        return redirect()->to(Portal::ticketUrl($ticket))->with('status', 'Risposta inviata.');
    }

    public function rate(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless(Portal::allows($ticket) && $ticket->stage->category === 'done', 404);

        $data = $request->validate([
            'rating' => ['required', Rule::in(array_keys(Ticket::RATINGS))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], ['rating.*' => 'Scegli un voto.']);

        $this->tickets->rate($ticket, (int) $data['rating'], $data['comment'] ?? null);

        return redirect()->to(Portal::ticketUrl($ticket))->with('status', 'Grazie per il voto.');
    }

    public function attachment(Ticket $ticket, Attachment $attachment): StreamedResponse
    {
        abort_unless(Portal::allows($ticket)
            && $attachment->message->ticket_id === $ticket->id
            && in_array($attachment->message->kind, self::VISIBLE_KINDS, true)
            && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    /** @return array<string, array<int, mixed>> */
    private function messageRules(): array
    {
        return [
            'body' => ['required', 'string', 'max:10000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => MessageRequest::FILE_RULES,
        ];
    }

    /** @return array<string, string> */
    private function messageMessages(): array
    {
        return ['title.required' => 'Scrivi l’oggetto.', ...(new MessageRequest)->messages(), 'files.max' => 'Puoi allegare al massimo 5 file.'];
    }

    /** @return list<UploadedFile> */
    private function files(Request $request): array
    {
        return array_values($request->file('files', []));
    }
}
