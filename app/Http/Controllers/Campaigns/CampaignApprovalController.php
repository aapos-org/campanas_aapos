<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Campaigns\CampaignApproval;
use App\Support\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Comments and approval of a campaign (review step). The rules live in CampaignApproval.
 */
class CampaignApprovalController extends Controller
{
    public function __construct(private readonly CampaignApproval $approval) {}

    public function request(Request $request, Campaign $campaign, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']], [], ['note' => 'nota']);
        $this->approval->request($campaign, $user, $data['note'] ?? null);

        return $this->done('Se pidió la aprobación de la campaña.');
    }

    public function approve(Request $request, Campaign $campaign, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']], [], ['note' => 'comentario']);
        $this->approval->approve($campaign, $user, $data['note'] ?? null);

        return $this->done('Campaña aprobada.');
    }

    public function changes(Request $request, Campaign $campaign, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], [], ['note' => 'qué cambiar']);
        $this->approval->requestChanges($campaign, $user, $data['note']);

        return $this->done('Se pidieron cambios a la campaña.');
    }

    public function comment(Request $request, Campaign $campaign, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], [], ['body' => 'comentario']);
        $comment = $this->approval->event($campaign, $user, 'comment', $data['body']);
        Audit::record('campaigns.commented', 'Comentario en la campaña', $campaign, ['comment_id' => $comment->id], $user);

        return back();
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
