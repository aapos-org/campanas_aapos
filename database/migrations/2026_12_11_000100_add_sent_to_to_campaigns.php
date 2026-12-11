<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who a campaign was sent to, as it was at sending time (audience, segment and tag names):
 * renaming or deleting the audience later does not change what the campaign shows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->jsonb('sent_to')->nullable()->after('segment_id');
        });

        // Campaigns already sent (or started) keep the names their audience has today.
        DB::table('campaigns')
            ->whereNull('sent_to')
            ->whereNotNull('audience_id')
            ->whereIn('status', ['sending', 'paused', 'sent', 'cancelled', 'failed'])
            ->orderBy('id')
            ->chunkById(500, function ($campaigns) {
                $audiences = DB::table('audiences')->whereIn('id', $campaigns->pluck('audience_id'))->pluck('name', 'id');
                $segments = DB::table('segments')->whereIn('id', $campaigns->pluck('segment_id')->filter())->pluck('name', 'id');

                foreach ($campaigns as $campaign) {
                    $tagIds = array_map('intval', (array) json_decode((string) ($campaign->tag_ids ?? '[]'), true));

                    DB::table('campaigns')->where('id', $campaign->id)->update(['sent_to' => json_encode([
                        'audience' => $audiences[$campaign->audience_id] ?? null,
                        'segment' => $campaign->segment_id ? ($segments[$campaign->segment_id] ?? null) : null,
                        'tags' => $tagIds === [] ? [] : DB::table('tags')->whereIn('id', $tagIds)->orderBy('name')->pluck('name')->all(),
                    ], JSON_UNESCAPED_UNICODE)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn('sent_to');
        });
    }
};
