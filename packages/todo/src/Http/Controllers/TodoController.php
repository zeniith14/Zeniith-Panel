<?php

namespace Modules\Todo\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Todo\Models\Task;

class TodoController extends Controller
{
    public function index(Request $request): View
    {
        $done = $request->boolean('done');

        return view('todo::index', [
            'tasks' => Task::query()->with('creator:id,name')->where('user_id', $request->user()->id)
                ->when($done, fn ($query) => $query->whereNotNull('done_at')->latest('done_at'), fn ($query) => $query->whereNull('done_at')
                    ->orderByDesc('is_important')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id'))
                ->paginate(50)->withQueryString(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'today' => LocalDate::today(),
            'done' => $done,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'due_on' => ['nullable', 'date'],
            'user_id' => ['nullable', 'exists:users,id'],
        ]);
        Task::query()->create(['user_id' => $data['user_id'] ?? $request->user()->id, 'created_by_id' => $request->user()->id, 'is_important' => $request->boolean('is_important')] + $data);

        return back()->with('status', 'Aggiunta.');
    }

    public function toggle(Request $request, int $task): RedirectResponse
    {
        $found = $this->mine($request, $task);
        $found->update(['done_at' => $found->done_at === null ? now() : null]);

        return back();
    }

    public function destroy(Request $request, int $task): RedirectResponse
    {
        $this->mine($request, $task)->delete();

        return back()->with('status', 'Eliminata.');
    }

    /** La lista è di chi deve fare la cosa; chi l'ha assegnata non la tocca più. */
    private function mine(Request $request, int $id): Task
    {
        return Task::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }
}
