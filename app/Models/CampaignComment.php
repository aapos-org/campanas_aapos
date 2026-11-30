<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A comment on a campaign, or an approval event in its timeline (requested, approved,
 * changes requested, approval voided by an edit). Events without a user are the system's.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $campaign_id
 * @property int|null $user_id
 * @property string $kind
 * @property string|null $body
 * @property Carbon|null $created_at
 */
#[Fillable(['organization_id', 'campaign_id', 'user_id', 'kind', 'body'])]
class CampaignComment extends Model
{
    use BelongsToOrganization;

    public const array KINDS = ['comment', 'requested', 'approved', 'changes_requested', 'invalidated'];

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
