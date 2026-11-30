<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('genres', function (Blueprint $table): void {
            $table->string('musicbrainz_mbid')->nullable()->unique()->after('normalised_name');
        });
    }

    public function down(): void
    {
        Schema::table('genres', function (Blueprint $table): void {
            $table->dropUnique(['musicbrainz_mbid']);
            $table->dropColumn('musicbrainz_mbid');
        });
    }
};
