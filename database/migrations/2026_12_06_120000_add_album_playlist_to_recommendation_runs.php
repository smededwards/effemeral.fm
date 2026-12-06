<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link playlist-discovery drafts to the playlist they were generated from.
     */
    public function up(): void
    {
        Schema::table('recommendation_runs', function (Blueprint $table): void {
            $table->foreignId('album_playlist_id')
                ->nullable()
                ->after('source')
                ->constrained('album_playlists')
                ->nullOnDelete();
        });
    }

    /**
     * Remove the optional playlist context from recommendation drafts.
     */
    public function down(): void
    {
        Schema::table('recommendation_runs', function (Blueprint $table): void {
            $table->dropForeign(['album_playlist_id']);
            $table->dropColumn('album_playlist_id');
        });
    }
};
