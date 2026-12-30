<?php

namespace Modules\Approvals\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Approvals\Models\Category;

class ApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $manages = $user->can('approvals.manage');
        $with = ['category:id,name', 'requester:id,name', 'approver:id,name'];

        return view('approvals::index', [
            'toDecide' => ApprovalRequest::query()->with($with)->where('status', 'pending')->where('approver_id', $user->id)->oldest()->get(),
            'requests' => ApprovalRequest::query()->with($with)->when(! $manages, fn ($query) => $query->where(fn ($own) => $own->where('requester_id', $user->id)->orWhere('approver_id', $user->id)))->latest()->orderByDesc('id')->paginate(25),
            'categories' => Category::query()->with('approver:id,name')->orderBy('name')->get(),
            'users' => $manages ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'approval_category_id' => ['required', Rule::exists('approval_categories', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ]);
        $category = Category::query()->findOrFail($data['approval_category_id']);
        if ($category->approver_id === $request->user()->id) {
            return back()->withInput()->withErrors(['approval_category_id' => 'Sei tu l’approvatore di questa categoria: non puoi approvare una tua richiesta.']);
        }
        ApprovalRequest::query()->create($data + ['requester_id' => $request->user()->id, 'approver_id' => $category->approver_id, 'status' => 'pending']);

        return back()->with('status', 'Richiesta inviata.');
    }

    /** Decide solo l'approvatore scritto sulla richiesta, e una volta sola. */
    public function decide(Request $request, ApprovalRequest $approvalRequest): RedirectResponse
    {
        abort_unless($approvalRequest->approver_id === $request->user()->id && $approvalRequest->requester_id !== $request->user()->id, 403);
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'refused'])], 'answer' => ['nullable', 'string', 'max:500']]);
        $changed = ApprovalRequest::query()->whereKey($approvalRequest->id)->where('status', 'pending')
            ->update(['status' => $data['status'], 'answer' => $data['answer'] ?? null, 'decided_at' => now()]);

        return $changed ? back()->with('status', 'Risposta registrata.') : back()->withErrors(['status' => 'La richiesta è già chiusa.']);
    }

    public function withdraw(Request $request, ApprovalRequest $approvalRequest): RedirectResponse
    {
        abort_unless($approvalRequest->requester_id === $request->user()->id, 403);
        ApprovalRequest::query()->whereKey($approvalRequest->id)->where('status', 'pending')->update(['status' => 'withdrawn', 'decided_at' => now()]);

        return back()->with('status', 'Richiesta ritirata.');
    }

    public function category(Request $request, ?Category $approvalCategory = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'approver_id' => ['required', 'exists:users,id']]) + ['is_active' => $request->boolean('is_active')];
        $approvalCategory?->exists ? $approvalCategory->update($data) : Category::query()->create($data);

        return back()->with('status', 'Categoria salvata.');
    }
}
