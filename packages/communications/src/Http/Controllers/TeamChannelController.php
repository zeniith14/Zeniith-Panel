<?php

namespace Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Communications\Models\TeamChannel;

/**
 * Canali interni di squadra in stile Odoo Discuss.
 */
class TeamChannelController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $channels = TeamChannel::query()
            ->withCount('messages')
            ->orderBy('name')
            ->get()
            ->filter(fn (TeamChannel $channel): bool => $channel->isAccessibleBy($user))
            ->values();

        $selectedId = $request->integer('channel') ?: $channels->first()?->id;
        $activeChannel = $channels->firstWhere('id', $selectedId);

        if ($activeChannel !== null) {
            $activeChannel->load(['messages.user:id,name', 'members:id,name']);
            $activeChannel->members()->syncWithoutDetaching([
                $user->id => ['last_read_at' => now()],
            ]);
        }

        return view('communications::channels.index', [
            'channels' => $channels,
            'activeChannel' => $activeChannel,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_private' => ['nullable', 'boolean'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $baseSlug = Str::slug($data['name']) ?: 'canale';
        $slug = $baseSlug;
        $suffix = 2;
        while (TeamChannel::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        $channel = TeamChannel::query()->create([
            'name' => trim($data['name']),
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'is_private' => $request->boolean('is_private'),
            'created_by' => $request->user()->id,
        ]);

        $memberIds = collect($data['member_ids'] ?? [])->push($request->user()->id)->unique()->all();
        $channel->members()->sync($memberIds);

        return redirect()->route('communications.channels.index', ['channel' => $channel->id])
            ->with('status', "Canale #{$channel->name} creato.");
    }

    public function storeMessage(Request $request, TeamChannel $channel): RedirectResponse
    {
        abort_unless($channel->isAccessibleBy($request->user()), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $channel->messages()->create([
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
        ]);

        $channel->members()->syncWithoutDetaching([
            $request->user()->id => ['last_read_at' => now()],
        ]);

        return redirect()->route('communications.channels.index', ['channel' => $channel->id]);
    }

    public function destroy(Request $request, TeamChannel $channel): RedirectResponse
    {
        abort_unless(
            $request->user()->isRoot()
            || $request->user()->can('communications.configure')
            || $channel->created_by === $request->user()->id,
            403,
        );

        $channel->delete();

        return redirect()->route('communications.channels.index')->with('status', 'Canale eliminato.');
    }
}
