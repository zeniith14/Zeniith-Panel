<?php

namespace Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Communications\Models\CannedResponse;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\Mailbox;
use Modules\Communications\Models\Webhook;

class SettingsController extends Controller
{
    public function index(): View
    {
        return view('communications::settings', [
            'mailboxes' => Mailbox::query()->orderBy('address')->get(),
            'webhooks' => Webhook::query()->orderBy('name')->get(),
            'cannedResponses' => CannedResponse::query()->orderBy('shortcut')->get(),
        ]);
    }

    public function storeMailbox(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'address' => ['required', 'email', 'max:190', 'unique:communication_mailboxes,address'],
            'host' => ['required', 'string', 'max:190'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(['ssl', 'starttls', 'none'])],
            'username' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:500'],
        ]);

        // La stessa casella letta anche dall'Assistenza farebbe nascere doppioni.
        if (Schema::hasTable('helpdesk_mailboxes') && DB::table('helpdesk_mailboxes')->whereRaw('lower(address) = ?', [mb_strtolower($data['address'])])->exists()) {
            throw ValidationException::withMessages(['address' => 'Questa casella è già letta dall\'Assistenza.']);
        }

        Mailbox::query()->create($data);

        return back()->with('status', 'Casella aggiunta. Entreranno le email che arrivano da adesso.');
    }

    public function destroyMailbox(Mailbox $mailbox): RedirectResponse
    {
        $mailbox->delete();

        return back()->with('status', 'Casella tolta. Le conversazioni restano.');
    }

    public function storeWebhook(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'channel' => ['required', Rule::in(Conversation::WEBHOOK_CHANNELS)],
            'outbound_url' => ['nullable', 'url:http,https', 'max:500'],
        ]);
        $secret = Str::random(48);
        $webhook = Webhook::query()->create([...$data, 'slug' => Str::lower(Str::random(32)), 'secret' => $secret]);

        return back()->with('secret', $secret)->with('status', "Webhook {$webhook->name} creato.");
    }

    public function destroyWebhook(Webhook $webhook): RedirectResponse
    {
        $webhook->delete();

        return back()->with('status', 'Webhook tolto.');
    }

    public function storeCannedResponse(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'shortcut' => ['required', 'string', 'max:50', 'regex:/^[a-zA-Z0-9_-]+$/', 'unique:communication_canned_responses,shortcut'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        CannedResponse::query()->create([
            ...$data,
            'shortcut' => Str::lower($data['shortcut']),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('status', 'Risposta rapida salvata.');
    }

    public function destroyCannedResponse(CannedResponse $cannedResponse): RedirectResponse
    {
        $cannedResponse->delete();

        return back()->with('status', 'Risposta rapida eliminata.');
    }
}
