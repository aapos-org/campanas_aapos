<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // Editorial calendar: the day a draft is planned for (sending is still scheduled_at).
            $table->date('planned_for')->nullable()->after('scheduled_at');
            // Smart Brevity score of version A, refreshed when its content or subject is saved.
            $table->unsignedTinyInteger('brevity_score')->nullable()->after('planned_for');
            $table->index(['organization_id', 'planned_for']);
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'planned_for']);
            $table->dropColumn(['planned_for', 'brevity_score']);
        });
    }
};
