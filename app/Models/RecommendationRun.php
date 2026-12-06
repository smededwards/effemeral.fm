<?php

namespace App\Models;

use Database\Factories\RecommendationRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reviewable album recommendation draft before Spotify sync.
 */
class RecommendationRun extends Model
{
    protected $fillable = [
        'source', 'album_playlist_id', 'status', 'generated_at', 'spotify_playlist_id', 'spotify_playlist_url',
        'synced_at', 'sync_error',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @use HasFactory<RecommendationRunFactory>
     */
    use HasFactory;

    /**
     * Return the ordered album recommendations in this draft.
     */
    public function albumRecommendations(): HasMany
    {
        return $this->hasMany(AlbumRecommendation::class)->orderBy('position');
    }

    /**
     * Return the Effemeral playlist used as discovery context, when applicable.
     */
    public function albumPlaylist(): BelongsTo
    {
        return $this->belongsTo(AlbumPlaylist::class);
    }
}
