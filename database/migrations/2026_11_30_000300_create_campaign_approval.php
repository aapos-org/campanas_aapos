<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // pending | approved | changes_requested (null: never requested).
            $table->string('approval_status', 20)->nullable()->after('brevity_score');
            $table->foreignId('approval_requested_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            $table->timestamp('approval_requested_at')->nullable()->after('approval_requested_by');
            $table->foreignId('approved_by')->nullable()->after('approval_requested_at')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            // Hash of what was approved (subject, preheader, sender, content and variants).
            $table->string('approval_fingerprint', 64)->nullable()->after('approved_at');
            $table->index(['organization_id', 'approval_status']);
        });

        Schema::create('campaign_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // comment | requested | approved | changes_requested | invalidated
            $table->string('kind', 20)->default('comment');
            $table->text('body')->nullable();
            $table->timestamps();
            $table->index(['campaign_id', 'created_at']);
        });

        // New permission «campaigns.approve» for the Admin role (same sync as the seeder).
        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_comments');

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'approval_status']);
            $table->dropConstrainedForeignId('approval_requested_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval_status', 'approval_requested_at', 'approved_at', 'approval_fingerprint']);
        });
    }
};
