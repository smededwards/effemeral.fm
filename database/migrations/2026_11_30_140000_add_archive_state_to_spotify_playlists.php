<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add a local archive state without changing imported Spotify data.
     */
    public function up(): void
    {
        Schema::table('spotify_playlists', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable()->after('last_import_attempted_at')->index();
        });
    }

    /**
     * Remove the local archive state.
     */
    public function down(): void
    {
        Schema::table('spotify_playlists', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });
    }
};
