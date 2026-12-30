<?php

namespace Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Talent\Models\Review;
use Modules\Talent\Models\Skill;

class TalentController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $manages = $user->can('talent.manage');

        return view('talent::index', [
            'skills' => Skill::query()->orderBy('name')->get(),
            'levels' => DB::table('talent_user_skills')->join('talent_skills', 'talent_skills.id', '=', 'skill_id')->join('users', 'users.id', '=', 'user_id')
                ->when(! $manages, fn ($query) => $query->where('user_id', $user->id))->orderBy('users.name')->orderBy('talent_skills.name')
                ->get(['users.name as person', 'talent_skills.name as skill', 'level']),
            // La valutazione la vedono l'interessato, chi la conduce e chi le gestisce.
            'reviews' => Review::query()->with(['user:id,name', 'reviewer:id,name'])
                ->when(! $manages, fn ($query) => $query->where(fn ($own) => $own->where('user_id', $user->id)->orWhere('reviewer_id', $user->id)))
                ->orderByRaw('closed_at is not null')->orderBy('due_on')->limit(100)->get(),
            'users' => $manages ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'manages' => $manages,
        ]);
    }

    public function skill(Request $request): RedirectResponse
    {
        Skill::query()->create($request->validate(['name' => ['required', 'string', 'max:100', 'unique:talent_skills,name']]));

        return back()->with('status', 'Competenza aggiunta.');
    }

    public function level(Request $request): RedirectResponse
    {
        $data = $request->validate(['skill_id' => ['required', 'exists:talent_skills,id'], 'user_id' => ['required', 'exists:users,id'], 'level' => ['required', 'integer', 'min:0', 'max:4']]);
        $where = ['skill_id' => $data['skill_id'], 'user_id' => $data['user_id']];
        if ((int) $data['level'] === 0) {
            DB::table('talent_user_skills')->where($where)->delete();
        } else {
            DB::table('talent_user_skills')->updateOrInsert($where, ['level' => $data['level'], 'updated_at' => now(), 'created_at' => now()]);
        }

        return back()->with('status', 'Livello salvato.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'reviewer_id' => ['required', 'exists:users,id', 'different:user_id'],
            'due_on' => ['required', 'date'],
        ], ['reviewer_id.different' => 'Nessuno si valuta da solo.']);
        Review::query()->create($data);

        return back()->with('status', 'Valutazione programmata.');
    }

    /** L'interessato scrive la sua parte, chi valuta la propria; chiusa non si tocca più. */
    public function write(Request $request, Review $talentReview): RedirectResponse
    {
        abort_if($talentReview->closed_at !== null, 422, 'La valutazione è chiusa.');
        $isSubject = $talentReview->user_id === $request->user()->id;
        $isReviewer = $talentReview->reviewer_id === $request->user()->id;
        abort_unless($isSubject || $isReviewer, 403);

        if ($isSubject) {
            $talentReview->update($request->validate(['self_assessment' => ['required', 'string', 'max:10000']]));
        } else {
            $data = $request->validate(['feedback' => ['nullable', 'string', 'max:10000'], 'goals' => ['nullable', 'string', 'max:10000']]);
            $talentReview->update($data + ($request->boolean('close') ? ['closed_at' => now()] : []));
        }

        return back()->with('status', 'Salvato.');
    }
}
