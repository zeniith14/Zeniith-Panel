<?php

namespace Modules\Communications\Http\Controllers;

use App\Contracts\TicketDesk;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Support\NewTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Communications\Jobs\DeliverMessage;
use Modules\Communications\Models\CannedResponse;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Support\ConversationPresenter;

/** La casella unica: la pagina e le chiamate che fa. */
class ConversationController extends Controller
{
    public function __construct(private readonly ConversationPresenter $presenter) {}

    public function index(Request $request): View
    {
        return view('communications::index', ['config' => [
            'url' => route('communications.index'),
            'open' => $request->integer('conversation') ?: null,
            'canReply' => $request->user()->can('communications.reply'),
            'currentUser' => $request->user()->name,
            'channels' => Conversation::CHANNELS,
            'statuses' => Conversation::STATUSES,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'cannedResponses' => CannedResponse::query()->orderBy('shortcut')->get(['id', 'shortcut', 'title', 'body']),
        ]]);
    }

    public function list(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'channel' => ['nullable', Rule::in(array_keys(Conversation::CHANNELS))],
            'status' => ['nullable', Rule::in(array_keys(Conversation::STATUSES))],
            'customer_id' => ['nullable', 'integer'],
            'unread' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim((string) ($filters['q'] ?? ''));

        $conversations = Conversation::query()->with(['customer', 'assignee'])
            ->when($filters['channel'] ?? null, fn ($query, $channel) => $query->where('channel', $channel))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('customer_id', $id))
            ->when($request->boolean('unread'), fn ($query) => $query->where('is_unread', true))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('subject', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('contact_address', 'like', $like)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like))
                        ->orWhereHas('messages', fn ($message) => $message->where('body', 'like', $like));
                });
            })
            ->orderByDesc('last_message_at')->orderByDesc('id')->limit(100)->get();

        return response()->json(['conversations' => $conversations->map($this->presenter->summary(...))->all()]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        if ($conversation->is_unread && $request->user()->can('communications.reply')) {
            $conversation->update(['is_unread' => false]);
        }

        return $this->respond($request, $conversation);
    }

    /** Una nota scritta da zero, per esempio dopo un incontro. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:20000'],
            'customer_code' => ['nullable', 'string', 'max:100'],
        ]);

        $conversation = DB::transaction(function () use ($data, $request): Conversation {
            $conversation = Conversation::query()->create([
                'channel' => 'internal_note',
                'subject' => $data['subject'],
                'customer_id' => $this->customerId($data['customer_code'] ?? null),
                'last_message_at' => now(),
            ]);
            $conversation->messages()->create([
                'channel' => 'internal_note', 'direction' => 'internal', 'body' => $data['body'],
                'user_id' => $request->user()->id, 'delivery_status' => 'sent', 'sent_at' => now(),
            ]);

            return $conversation;
        });

        return $this->respond($request, $conversation);
    }

    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(Conversation::STATUSES))],
            'assignee_id' => ['sometimes', 'nullable', 'exists:users,id'],
            'customer_code' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        if (array_key_exists('customer_code', $data)) {
            $data['customer_id'] = $this->customerId($data['customer_code']);
            unset($data['customer_code']);
        }

        $conversation->update($data);

        return $this->respond($request, $conversation);
    }

    public function message(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
            'note' => ['required', 'boolean'],
        ]);

        if (! $data['note'] && ! ($this->presenter->detail($conversation, $request->user())['can_answer'])) {
            throw ValidationException::withMessages(['body' => 'Da qui non si può rispondere su questo canale: scrivi una nota interna.']);
        }

        $message = DB::transaction(function () use ($conversation, $data, $request) {
            $message = $conversation->messages()->create([
                'channel' => $data['note'] ? 'internal_note' : $conversation->channel,
                'direction' => $data['note'] ? 'internal' : 'outbound',
                'body' => $data['body'],
                'user_id' => $request->user()->id,
                'delivery_status' => $data['note'] ? 'sent' : 'queued',
                'sent_at' => now(),
            ]);

            if (! $data['note'] && $conversation->channel === 'email') {
                $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
                $message->setExternalId('comm-email', Str::uuid().'@'.$host);
            }

            $conversation->update(['last_message_at' => now(), 'status' => $data['note'] ? $conversation->status : 'pending']);

            return $message;
        });

        if (! $data['note']) {
            DeliverMessage::dispatch($message->id)->afterCommit();
        }

        return $this->respond($request, $conversation);
    }

    public function ticket(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless(app()->bound(TicketDesk::class) && $request->user()->can('tickets.create'), 403);
        abort_if($conversation->ticket_id !== null, 409, 'Il ticket c\'è già.');

        $text = $conversation->messages()->get()->map(fn ($message): string => $message->body)->implode("\n\n---\n\n");
        $ticket = app(TicketDesk::class)->open(new NewTicket(
            title: Str::limit($conversation->subject, 200),
            description: Str::limit($text, 15000),
            channel: $conversation->channel === 'call_log' ? 'voice' : $conversation->channel,
            customer: $conversation->customer,
        ));
        $conversation->update(['ticket_id' => $ticket['ticket_id']]);

        return $this->respond($request, $conversation);
    }

    private function customerId(?string $code): ?int
    {
        if (blank($code)) {
            return null;
        }

        return Customer::query()->where('code', trim($code))->value('id')
            ?? throw ValidationException::withMessages(['customer_code' => 'Nessun cliente con questo codice.']);
    }

    private function respond(Request $request, Conversation $conversation): JsonResponse
    {
        return response()->json(['conversation' => $this->presenter->detail($conversation->refresh(), $request->user())]);
    }
}
