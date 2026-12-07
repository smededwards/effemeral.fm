<?php

use App\Http\Controllers\AlbumPlaylistAlbumsController;
use App\Http\Controllers\AlbumPlaylistController;
use App\Http\Controllers\AlbumPlaylistSpotifyController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ListeningArchiveController;
use App\Http\Controllers\MusicBrainzDiscographyController;
use App\Http\Controllers\MusicPageController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\RecommendationPlaylistController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SpotifyAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('private')->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/imports', [DashboardController::class, 'imports'])->name('imports.index');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('/library', [DashboardController::class, 'library'])->name('library.index');
    Route::get('/playlists', [DashboardController::class, 'playlists'])->name('playlists.index');
    Route::get('/spotify-playlists', [DashboardController::class, 'spotifyPlaylists'])->name('spotify-playlists.index');
    Route::post(
        '/spotify-playlists/{spotifyPlaylist}/archive',
        [DashboardController::class, 'toggleSpotifyPlaylistArchive'],
    )->name('spotify-playlists.archive');
    Route::post('/playlists', [AlbumPlaylistController::class, 'store'])->name('album-playlists.store');
    Route::get('/playlists/{albumPlaylist}', [AlbumPlaylistController::class, 'show'])->name('album-playlists.show');
    Route::post('/playlists/{albumPlaylist}/discover', [AlbumPlaylistController::class, 'discoverRelatedAlbums'])
        ->name('album-playlists.discover');
    Route::get('/playlists/{albumPlaylist}/export.csv', [AlbumPlaylistController::class, 'export'])->name('album-playlists.export');
    Route::patch('/playlists/{albumPlaylist}', [AlbumPlaylistController::class, 'update'])->name('album-playlists.update');
    Route::post('/playlists/{albumPlaylist}/pin', [AlbumPlaylistController::class, 'togglePin'])->name('album-playlists.pin');
    Route::post('/playlists/{albumPlaylist}/archive', [AlbumPlaylistController::class, 'toggleArchive'])->name('album-playlists.archive');
    Route::delete('/playlists/{albumPlaylist}', [AlbumPlaylistController::class, 'destroy'])->name('album-playlists.destroy');
    Route::post('/playlists/{albumPlaylist}/name/refresh', [AlbumPlaylistController::class, 'refreshName'])->name('album-playlists.name.refresh');
    Route::post('/playlists/{albumPlaylist}/spotify/preview', [AlbumPlaylistSpotifyController::class, 'preview'])->name('album-playlists.spotify.preview');
    Route::get('/playlists/{albumPlaylist}/spotify/reconcile', [AlbumPlaylistSpotifyController::class, 'reconcile'])->name('album-playlists.spotify.reconcile');
    Route::post('/playlists/{albumPlaylist}/spotify/reconcile', [AlbumPlaylistSpotifyController::class, 'importReconciled'])->name('album-playlists.spotify.reconcile.import');
    Route::post('/playlists/{albumPlaylist}/spotify/sync', [AlbumPlaylistSpotifyController::class, 'sync'])->name('album-playlists.spotify.sync');
    Route::post('/playlists/{albumPlaylist}/spotify/recover', [AlbumPlaylistSpotifyController::class, 'recover'])->name('album-playlists.spotify.recover');
    Route::post('/playlists/{albumPlaylist}/albums', [AlbumPlaylistAlbumsController::class, 'store'])->name('album-playlists.albums.store');
    Route::post('/playlists/{albumPlaylist}/spotify-albums', [AlbumPlaylistAlbumsController::class, 'importSpotify'])
        ->name('album-playlists.spotify-albums.store');
    Route::delete('/playlists/{albumPlaylist}/albums', [AlbumPlaylistAlbumsController::class, 'destroyAll'])->name('album-playlists.albums.destroy-all');
    Route::delete('/playlists/{albumPlaylist}/incomplete-albums', [AlbumPlaylistAlbumsController::class, 'destroyIncomplete'])->name('album-playlists.incomplete-albums.destroy');
    Route::delete('/playlists/{albumPlaylist}/albums/{album}', [AlbumPlaylistAlbumsController::class, 'destroy'])->name('album-playlists.albums.destroy');
    Route::post('/playlists/{albumPlaylist}/albums/{album}/move', [AlbumPlaylistAlbumsController::class, 'move'])->name('album-playlists.albums.move');
    Route::patch('/playlists/{albumPlaylist}/albums/order', [AlbumPlaylistAlbumsController::class, 'reorder'])
        ->name('album-playlists.albums.reorder');
    Route::get('/listening', [ListeningArchiveController::class, 'index'])->name('listening.index');
    Route::get('/recommendations', [RecommendationController::class, 'index'])->name('recommendations.index');
    Route::get('/catalogue/styles', [CatalogueController::class, 'styles'])->name('catalogue.styles');
    Route::get('/catalogue', [CatalogueController::class, 'catalogue'])->name('catalogue.index');
    Route::get('/genres/{genre}', [MusicPageController::class, 'genre'])->name('genres.show');
    Route::get('/artists/{artist}', [MusicPageController::class, 'artist'])->name('artists.show');
    Route::get('/albums/{album}', [MusicPageController::class, 'album'])->name('albums.show');
    Route::get('/spotify-playlists/{spotifyPlaylist}', [MusicPageController::class, 'spotifyPlaylist'])->name('spotify-playlists.show');
    Route::post('/catalogue/discover', [CatalogueController::class, 'discoverRecommendations'])->name('catalogue.discover');
    Route::post('/catalogue/discography', [CatalogueController::class, 'discographyRecommendations'])->name('catalogue.discography');
    Route::post('/imports/lastfm', [ImportController::class, 'lastFm'])->name('imports.lastfm');
    Route::post('/imports/lastfm/full', [ImportController::class, 'fullLastFm'])->name('imports.lastfm.full');
    Route::post('/imports/lastfm/{importRun}/retry', [ImportController::class, 'retryLastFm'])->name('imports.lastfm.retry');
    Route::post('/imports/spotify/albums', [ImportController::class, 'spotifyAlbums'])->name('imports.spotify.albums');
    Route::post('/imports/spotify/liked-tracks', [ImportController::class, 'spotifyLikedTracks'])->name('imports.spotify.liked-tracks');
    Route::post('/imports/spotify/playlists', [ImportController::class, 'spotifyPlaylists'])->name('imports.spotify.playlists');
    Route::post('/imports/spotify/playlists/{playlist}/retry', [ImportController::class, 'retrySpotifyPlaylist'])->name('imports.spotify.playlists.retry');
    Route::post('/albums/{album}/completion/complete', [RecommendationController::class, 'markComplete'])->name('albums.completion.complete');
    Route::post('/albums/{album}/completion/incomplete', [RecommendationController::class, 'markIncomplete'])->name('albums.completion.incomplete');
    Route::post('/albums/{album}/completion/clear', [RecommendationController::class, 'clearCompletionOverride'])->name('albums.completion.clear');
    Route::post('/artists/{artist}/genres', [RecommendationController::class, 'updateArtistGenres'])->name('artists.genres.update');
    Route::delete('/artists/{artist}/genres/{genre}', [RecommendationController::class, 'removeArtistGenre'])->name('artists.genres.destroy');
    Route::post('/artists/{artist}/musicbrainz-discography', [MusicBrainzDiscographyController::class, 'store'])->name('artists.musicbrainz-discography.store');
    Route::patch('/artists/{artist}/location', [MusicPageController::class, 'updateArtistLocation'])->name('artists.location.update');
    Route::post('/playlists/albums', [AlbumPlaylistAlbumsController::class, 'bulkStore'])->name('album-playlists.albums.bulk-store');
    Route::post('/recommendations/generate', [RecommendationController::class, 'generate'])->name('recommendations.generate');
    Route::post('/recommendations/create', [RecommendationController::class, 'createManual'])->name('recommendations.create');
    Route::post('/recommendations/{recommendationRun}/albums', [RecommendationController::class, 'addAlbums'])->name('recommendations.albums.add');
    Route::post('/recommendations/{recommendationRun}/albums/{albumRecommendation}/remove', [RecommendationController::class, 'removeAlbum'])->name('recommendations.albums.remove');
    Route::get('/recommendations/{recommendationRun}/review', [RecommendationPlaylistController::class, 'review'])->name('recommendations.review.page');
    Route::post('/recommendations/{recommendationRun}/add-to-playlist', [RecommendationPlaylistController::class, 'addToPlaylist'])->name('recommendations.add-to-playlist');
    Route::get('/recommendations/audit', [RecommendationPlaylistController::class, 'audit'])->name('recommendations.audit');
    Route::post('/recommendations/{recommendationRun}/sync', [RecommendationPlaylistController::class, 'sync'])->name('recommendations.sync');
    Route::post('/recommendations/{recommendationRun}/review', [RecommendationController::class, 'review'])->name('recommendations.review');
    Route::get('/auth/spotify', [SpotifyAuthController::class, 'redirect'])->name('auth.spotify');
    Route::get('/auth/spotify/callback', [SpotifyAuthController::class, 'callback'])->name('auth.spotify.callback');
    Route::post('/auth/spotify/disconnect', [SpotifyAuthController::class, 'disconnect'])->name('auth.spotify.disconnect');
});
