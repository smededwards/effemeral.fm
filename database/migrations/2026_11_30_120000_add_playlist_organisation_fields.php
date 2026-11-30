<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add local organisation state to Effemeral playlists.
     */
    public function up(): void
    {
        Schema::table('album_playlists', function (Blueprint $table): void {
            $table->boolean('is_pinned')->default(false)->index();
            $table->timestamp('archived_at')->nullable()->index();
        });
    }

    /**
     * Remove local organisation state from Effemeral playlists.
     */
    public function down(): void
    {
        Schema::table('album_playlists', function (Blueprint $table): void {
            $table->dropColumn(['is_pinned', 'archived_at']);
        });
    }
};
