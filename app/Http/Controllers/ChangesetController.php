<?php

namespace App\Http\Controllers;

use App\Changesets\ChangesetRefused;
use App\Changesets\ChangesetStatus;
use App\Changesets\ReviewChangeset;
use App\Models\Changeset;
use App\Models\User;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ChangesetController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->user($request);
        $waiting = $request->boolean('waiting');

        $visible = Changeset::query()
            ->unless($user->is_reviewer, fn ($query) => $query->where('proposed_by', $user->id));

        return view('changesets.index', [
            'waiting' => $waiting,
            'waitingCount' => $visible->clone()->waiting()->count(),
            'changesets' => $visible
                ->with('proposer')
                ->withCount('items')
                ->when($waiting, fn ($query) => $query->waiting())
                ->latest('id')
                ->simplePaginate(20)
                ->withQueryString(),
        ]);
    }

    public function show(Request $request, Changeset $changeset, ReviewChangeset $review): View
    {
        $user = $this->user($request);

        abort_unless($user->is_reviewer || $changeset->proposed_by === $user->id, 404);

        return view('changesets.show', [
            'changeset' => $changeset->load(['proposer', 'items', 'events.user']),
            'status' => $changeset->currentStatus(),
            'canReview' => Gate::allows('review', $changeset),
            'moved' => $changeset->currentStatus() === ChangesetStatus::Pending ? $review->moved($changeset) : [],
        ]);
    }

    public function approve(Request $request, string $id, ReviewChangeset $review): RedirectResponse
    {
        return $this->act($id, fn () => $review->approve($id, $this->user($request)));
    }

    public function reject(Request $request, string $id, ReviewChangeset $review): RedirectResponse
    {
        $input = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->act($id, fn () => $review->reject($id, $this->user($request), $input['note'] ?? null));
    }

    public function revert(Request $request, string $id, ReviewChangeset $review): RedirectResponse
    {
        return $this->act($id, fn () => $review->revert($id, $this->user($request)));
    }

    /** @param  Closure(): Changeset  $action */
    private function act(string $id, Closure $action): RedirectResponse
    {
        $back = redirect()->route('changesets.show', $id);

        try {
            $action();
        } catch (ChangesetRefused $refusal) {
            return $back->withErrors($refusal->getMessage());
        }

        return $back;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
