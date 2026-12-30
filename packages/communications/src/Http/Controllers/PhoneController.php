<?php

namespace Modules\Communications\Http\Controllers;

use App\Contracts\TicketDesk;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\LocalDate;
use App\Support\NewTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Communications\Models\CallRecord;
use Modules\Communications\Support\Inbox;

/**
 * Telefono aziendale: registro chiamate, chiamate perse da richiamare,
 * registrazione chiamate manuali, rubrica clienti/interni e apertura ticket.
 */
class PhoneController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'direction' => ['nullable', Rule::in(array_keys(CallRecord::DIRECTIONS))],
            'status' => ['nullable', Rule::in(array_keys(CallRecord::STATUSES))],
            'pending_callback' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim((string) ($filters['q'] ?? ''));

        $calls = CallRecord::query()
            ->with(['customer:id,name,code', 'user:id,name', 'conversation:id,subject'])
            ->when($filters['direction'] ?? null, fn ($query, $dir) => $query->where('direction', $dir))
            ->when($filters['status'] ?? null, fn ($query, $st) => $query->where('status', $st))
            ->when($request->boolean('pending_callback'), fn ($query) => $query
                ->where('direction', 'inbound')
                ->whereIn('status', ['missed', 'voicemail'])
                ->where('follow_up_done', false))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('phone', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('notes', 'like', $like)
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like));
                });
            })
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $todayStart = LocalDate::today()->startOfDay()->utc();
        $todayCount = CallRecord::query()->where('started_at', '>=', $todayStart)->count();
        $answeredCount = CallRecord::query()->where('status', 'answered')->count();
        $pendingCallbacks = CallRecord::query()
            ->where('direction', 'inbound')
            ->whereIn('status', ['missed', 'voicemail'])
            ->where('follow_up_done', false)
            ->count();
        $avgDuration = (int) round((float) CallRecord::query()->where('status', 'answered')->avg('duration_seconds'));

        return view('communications::phone.index', [
            'calls' => $calls,
            'filters' => [
                'direction' => $filters['direction'] ?? '',
                'status' => $filters['status'] ?? '',
                'pending_callback' => $request->boolean('pending_callback'),
                'q' => $search,
            ],
            'stats' => [
                'today' => $todayCount,
                'answered' => $answeredCount,
                'pending_callbacks' => $pendingCallbacks,
                'avg_duration' => gmdate('i:s', max(0, $avgDuration)),
            ],
            'directions' => CallRecord::DIRECTIONS,
            'statuses' => CallRecord::STATUSES,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone']),
            'canOpenTicket' => app()->bound(TicketDesk::class) && $request->user()->can('tickets.create'),
        ]);
    }

    public function store(Request $request, Inbox $inbox): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(array_keys(CallRecord::DIRECTIONS))],
            'status' => ['required', Rule::in(array_keys(CallRecord::STATUSES))],
            'phone' => ['required', 'string', 'max:60'],
            'contact_name' => ['nullable', 'string', 'max:190'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'extension' => ['nullable', 'string', 'max:30'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'started_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $startedAt = filled($data['started_at'] ?? null) ? now()->parse($data['started_at']) : now();
        $duration = (int) ($data['duration_seconds'] ?? 0);
        $externalId = 'manual-call-'.Str::uuid();

        $directionLabel = mb_strtolower(CallRecord::DIRECTIONS[$data['direction']]);
        $statusLabel = mb_strtolower(CallRecord::STATUSES[$data['status']]);
        $body = "Chiamata {$directionLabel} ({$statusLabel})".($duration > 0 ? ', durata '.gmdate('H:i:s', $duration) : '');
        if (filled($data['notes'] ?? null)) {
            $body .= "\n".$data['notes'];
        }

        $stored = $inbox->receive([
            'provider' => 'comm-call-manual',
            'external_id' => $externalId,
            'channel' => 'call_log',
            'address' => $data['phone'],
            'name' => $data['contact_name'] ?? null,
            'body' => $body,
            'sent_at' => $startedAt,
            'direction' => $data['direction'],
        ]);

        $customerId = $data['customer_id'] ?? $stored?->conversation?->customer_id;
        if ($stored !== null && $customerId !== null && $stored->conversation->customer_id === null) {
            $stored->conversation->update(['customer_id' => $customerId]);
        }

        CallRecord::query()->create([
            'external_id' => $externalId,
            'conversation_id' => $stored?->conversation_id,
            'customer_id' => $customerId,
            'user_id' => $request->user()->id,
            'direction' => $data['direction'],
            'status' => $data['status'],
            'phone' => $data['phone'],
            'contact_name' => $data['contact_name'] ?? null,
            'extension' => $data['extension'] ?? null,
            'duration_seconds' => $duration,
            'started_at' => $startedAt,
            'notes' => $data['notes'] ?? null,
            'follow_up_done' => $data['status'] === 'answered' || $data['direction'] === 'outbound',
        ]);

        return redirect()->route('communications.phone.index')->with('status', 'Chiamata registrata.');
    }

    public function update(Request $request, CallRecord $call): RedirectResponse
    {
        $data = $request->validate([
            'follow_up_done' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'customer_id' => ['sometimes', 'nullable', 'exists:customers,id'],
        ]);

        $call->update($data);

        if (array_key_exists('customer_id', $data) && $call->conversation !== null) {
            $call->conversation->update(['customer_id' => $data['customer_id']]);
        }

        return back()->with('status', 'Chiamata aggiornata.');
    }

    public function openTicket(Request $request, CallRecord $call): RedirectResponse
    {
        abort_unless(app()->bound(TicketDesk::class) && $request->user()->can('tickets.create'), 403);
        abort_if($call->ticket_id !== null, 409, 'Il ticket esiste già per questa chiamata.');

        $description = "Chiamata {$call->phone} del {$call->started_at->toDisplayTimezone()->format('d/m/Y H:i')}\n"
            .'Esito: '.(CallRecord::STATUSES[$call->status] ?? $call->status)
            .($call->notes ? "\n\nNote:\n{$call->notes}" : '');

        $ticket = app(TicketDesk::class)->open(new NewTicket(
            title: Str::limit('Chiamata da '.($call->customer?->name ?? $call->contact_name ?? $call->phone), 200),
            description: $description,
            channel: 'voice',
            customer: $call->customer,
        ));

        $call->update(['ticket_id' => $ticket['ticket_id'], 'follow_up_done' => true]);

        return back()->with('status', 'Ticket aperto dalla chiamata.');
    }

    public function directory(Request $request, CustomerExtensionRegistry $extensions): View
    {
        $search = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $customers = Customer::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('code', 'like', $like);
            }))
            ->orderBy('name')
            ->limit(150)
            ->get(['id', 'code', 'name', 'phone', 'email']);

        $users = User::query()
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)->orWhere('email', 'like', $like);
            }))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // Interni Grandstream UCM se il plugin voip-ucm è attivo (nessun accoppiamento rigido).
        $ucmExtensions = collect();
        if (Schema::hasTable('ucm_extensions')) {
            $ucmExtensions = DB::table('ucm_extensions')
                ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($like): void {
                    $inner->where('extension', 'like', $like)->orWhere('employee_name', 'like', $like);
                }))
                ->orderBy('extension')
                ->limit(150)
                ->get(['extension', 'employee_name']);
        }

        return view('communications::phone.directory', [
            'customers' => $customers,
            'users' => $users,
            'ucmExtensions' => $ucmExtensions,
            'search' => $search,
        ]);
    }
}
