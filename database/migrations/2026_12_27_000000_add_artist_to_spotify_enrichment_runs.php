<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spotify_album_enrichment_runs', function (Blueprint $table): void {
            $table->unsignedBigInteger('artist_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('spotify_album_enrichment_runs', function (Blueprint $table): void {
            $table->dropColumn('artist_id');
        });
    }
};
