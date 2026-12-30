<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTeamRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TeamsController extends Controller
{
    public function index(): View
    {
        return view('admin.teams.index', [
            'teams' => Team::query()->with('members:id,name')->orderBy('name')->get(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(SaveTeamRequest $request): RedirectResponse
    {
        return $this->save(new Team, $request, 'Squadra creata.');
    }

    public function update(SaveTeamRequest $request, Team $team): RedirectResponse
    {
        return $this->save($team, $request, 'Squadra aggiornata.');
    }

    public function destroy(Team $team): RedirectResponse
    {
        $team->delete();

        return redirect()->route('admin.teams.index')->with('status', 'Squadra eliminata. Le persone e il loro lavoro restano.');
    }

    private function save(Team $team, SaveTeamRequest $request, string $status): RedirectResponse
    {
        $team->fill($request->safe()->only(['name', 'leader_id']))->save();
        $team->members()->sync($request->validated('members', []));

        return redirect()->route('admin.teams.index')->with('status', $status);
    }
}
