<?php

namespace App\Services\Ai;

use App\Models\AiAssistantSetting;
use App\Models\Campaign;

/**
 * Keeps campaigns.brevity_score (version A) up to date for the calendar and the approval
 * view, with the organization's maximum of words. Historic campaigns are never scored.
 */
class BrevityScorer
{
    public function __construct(private readonly ContentLint $lint) {}

    public function refresh(Campaign $campaign): void
    {
        if ($campaign->is_historic || $campaign->isAutomation()) {
            return;
        }

        $score = blank($campaign->html) && blank($campaign->subject)
            ? null
            : (int) $this->lint->check(
                (string) $campaign->subject,
                $campaign->preheader,
                (string) $campaign->html,
                AiAssistantSetting::current()->smart_brevity_max_words,
                true,
            )['metrics']['score'];

        if ($campaign->brevity_score !== $score) {
            $campaign->forceFill(['brevity_score' => $score])->saveQuietly();
        }
    }
}
