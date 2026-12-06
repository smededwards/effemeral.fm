const playlistPreferenceKey = 'effemeral-playlist-preferences';

/**
 * Keep playlist browsing preferences local to this browser without making them
 * a requirement for server-rendered filtering.
 */
const preferenceForm = document.querySelector('[data-playlist-preferences]');

if (preferenceForm) {
    const sort = preferenceForm.querySelector('[name="playlist_sort"]');
    const view = preferenceForm.querySelector('[name="playlist_view"]');
    const params = new URLSearchParams(window.location.search);

    try {
        const saved = JSON.parse(window.localStorage.getItem(playlistPreferenceKey) || '{}');
        let restored = false;

        if (sort && !params.has('playlist_sort') && typeof saved.sort === 'string') {
            sort.value = saved.sort;
            restored = sort.value === saved.sort;
        }

        if (view && !params.has('playlist_view') && typeof saved.view === 'string') {
            view.value = saved.view;
            restored = view.value === saved.view || restored;
        }

        if (restored && typeof preferenceForm.requestSubmit === 'function') {
            preferenceForm.requestSubmit();
        }
    } catch {
        // Server defaults remain available when browser storage is unavailable.
    }

    preferenceForm.addEventListener('change', () => {
        try {
            window.localStorage.setItem(playlistPreferenceKey, JSON.stringify({
                sort: sort?.value,
                view: view?.value,
            }));
        } catch {
            // Filtering still works for the current request.
        }
    });
}
