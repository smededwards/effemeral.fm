const themeStorageKey = 'effemeral-theme';
const themes = ['system', 'light', 'dark'];

/**
 * Read the saved theme without making private-browsing storage errors fatal.
 *
 * @returns {string|null} The saved theme, when available.
 */
const readSavedTheme = () => {
    try {
        return window.localStorage.getItem(themeStorageKey);
    } catch {
        return null;
    }
};

/**
 * Persist the selected theme when browser storage is available.
 *
 * @param {string} theme The selected theme.
 * @returns {void}
 */
const saveTheme = (theme) => {
    try {
        window.localStorage.setItem(themeStorageKey, theme);
    } catch {
        // The in-memory theme still works when storage is unavailable.
    }
};

/**
 * Apply the selected colour theme and keep the control state accessible.
 *
 * @param {string} theme The supported theme name.
 * @param {HTMLElement|null} toggle The theme toggle control.
 */
const applyTheme = (theme, toggle) => {
    const selectedTheme = themes.includes(theme) ? theme : 'system';
    const labels = {
        system: 'Theme: System',
        light: 'Theme: Light',
        dark: 'Theme: Dark',
    };
    const icons = { system: '◐', light: '☼', dark: '☾' };

    document.documentElement.dataset.theme = selectedTheme;
    toggle?.setAttribute('aria-label', labels[selectedTheme] + '. Activate to change theme.');
    toggle?.querySelector('[data-theme-label]')?.replaceChildren(labels[selectedTheme]);
    toggle?.querySelector('[data-theme-icon]')?.replaceChildren(icons[selectedTheme]);
};

const savedTheme = readSavedTheme() || 'system';

applyTheme(savedTheme, document.querySelector('[data-theme-toggle]'));

document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
    toggle.addEventListener('click', () => {
        const currentTheme = document.documentElement.dataset.theme;
        const currentIndex = themes.indexOf(currentTheme);
        const nextTheme = themes[(currentIndex + 1) % themes.length];

        saveTheme(nextTheme);
        applyTheme(nextTheme, toggle);
    });
});
