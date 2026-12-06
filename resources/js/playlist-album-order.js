/**
 * Add progressive drag-and-drop ordering to playlist albums.
 */
document.querySelectorAll('[data-playlist-album-order]').forEach((list) => {
    let draggedItem = null;

    const albumItems = () => [...list.querySelectorAll('[data-album-id]')];

    const persistOrder = async () => {
        const response = await fetch(list.dataset.endpoint, {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({
                album_ids: albumItems().map((item) => Number(item.dataset.albumId)),
            }),
        });

        if (!response.ok) {
            throw new Error('The album order could not be saved.');
        }

        window.location.reload();
    };

    albumItems().forEach((item) => {
        item.addEventListener('dragstart', (event) => {
            draggedItem = item;
            item.classList.add('is-dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', item.dataset.albumId);
        });

        item.addEventListener('dragover', (event) => {
            event.preventDefault();
            if (draggedItem === null || draggedItem === item) {
                return;
            }

            const itemBounds = item.getBoundingClientRect();
            const insertBefore = event.clientY < itemBounds.top + itemBounds.height / 2;
            list.insertBefore(draggedItem, insertBefore ? item : item.nextSibling);
        });

        item.addEventListener('dragend', async () => {
            if (draggedItem === null) {
                return;
            }

            draggedItem.classList.remove('is-dragging');
            draggedItem = null;

            try {
                await persistOrder();
            } catch (error) {
                window.alert(error.message);
                window.location.reload();
            }
        });
    });
});
