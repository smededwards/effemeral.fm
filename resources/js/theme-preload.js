/**
 * Apply the saved theme before the page stylesheet paints.
 *
 * @returns {void}
 */
const applySavedTheme = () => {
    let theme = 'system';

    try {
        const savedTheme = window.localStorage.getItem('effemeral-theme');

        if (['system', 'light', 'dark'].includes(savedTheme)) {
            theme = savedTheme;
        }
    } catch {
        // The CSS system preference remains the safe fallback.
    }

    document.documentElement.dataset.theme = theme;
};

applySavedTheme();
