// Keep catalogue playlist destination behavior in the compiled asset so the form stays markup-only.
const destination = document.querySelector('[data-catalogue-playlist-destination]');
const existingPlaylist = document.querySelector('[data-catalogue-existing-playlist]');

if (destination && existingPlaylist) {
    const playlistSelect = existingPlaylist.querySelector('select');

    const updateDestination = () => {
        const isExisting = destination.value === 'existing';

        existingPlaylist.hidden = !isExisting;
        existingPlaylist.setAttribute('aria-hidden', String(!isExisting));

        if (playlistSelect) {
            playlistSelect.disabled = !isExisting;
            playlistSelect.required = isExisting;
        }
    };

    destination.addEventListener('change', updateDestination);
    updateDestination();
}
