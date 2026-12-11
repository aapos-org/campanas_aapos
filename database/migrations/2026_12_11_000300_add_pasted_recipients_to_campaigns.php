<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Destinatarios pegados»: a campaign can go to a pasted list of addresses instead of an
 * audience. Those recipients are not saved as contacts (campaign_recipients.contact_id null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // audience | pasted
            $table->string('recipient_source', 10)->default('audience')->after('segment_id');
            $table->jsonb('pasted_emails')->nullable()->after('recipient_source');
        });

        // Without a contact, the (campaign_id, contact_id) index does not stop duplicates.
        DB::statement('CREATE UNIQUE INDEX campaign_recipients_campaign_email_unique ON campaign_recipients (campaign_id, email) WHERE contact_id IS NULL AND automation_run_id IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS campaign_recipients_campaign_email_unique');

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['recipient_source', 'pasted_emails']);
        });
    }
};
