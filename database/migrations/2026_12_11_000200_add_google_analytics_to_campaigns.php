<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Seguimiento de Google Analytics»: UTM parameters on the links to the organization's sites.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->boolean('ga_tracking')->default(true)->after('track_clicks');
            $table->string('ga_title', 100)->nullable()->after('ga_tracking');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['ga_tracking', 'ga_title']);
        });
    }
};
