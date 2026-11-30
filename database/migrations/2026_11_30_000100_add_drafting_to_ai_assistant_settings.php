<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistant_settings', function (Blueprint $table) {
            // «Redactar con IA» in the editor (uses the same key, quota and audit as the review).
            $table->boolean('drafting_enabled')->default(true)->after('manual_review_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_settings', function (Blueprint $table) {
            $table->dropColumn('drafting_enabled');
        });
    }
};
