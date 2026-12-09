/**
 * Manage the responsive navigation sheet without changing server-rendered links.
 *
 * @returns {void}
 */
const initialiseSidebar = () => {
    const sidebar = document.querySelector('[data-sidebar]');
    const toggle = sidebar?.querySelector('[data-sidebar-toggle]');
    const panel = sidebar?.querySelector('[data-sidebar-panel]');
    const closeButtons = sidebar?.querySelectorAll('[data-sidebar-close]');
    const backdrop = sidebar?.querySelector('.archive-sidebar-backdrop');
    const mobileQuery = window.matchMedia('(max-width: 39.999rem)');

    if (!sidebar || !toggle || !panel || !backdrop || !closeButtons?.length) {
        return;
    }

    const setOpen = (isOpen, restoreFocus = true) => {
        const open = mobileQuery.matches && isOpen;

        sidebar.dataset.sidebarOpen = String(open);
        toggle.setAttribute('aria-expanded', String(open));
        panel.setAttribute('aria-hidden', String(mobileQuery.matches && !open));
        panel.inert = mobileQuery.matches && !open;
        closeButtons.forEach((button) => {
            button.tabIndex = open ? 0 : -1;
        });
        document.body.style.overflow = open ? 'hidden' : '';

        if (open) {
            panel.querySelector('[data-sidebar-close], a')?.focus();
        } else if (restoreFocus && mobileQuery.matches) {
            toggle.focus();
        }
    };

    const focusableSelector = [
        'a[href]',
        'button:not([disabled])',
        'input:not([disabled])',
        'select:not([disabled])',
        'textarea:not([disabled])',
        '[tabindex]:not([tabindex="-1"])',
    ].join(',');

    toggle.addEventListener('click', () => {
        setOpen(sidebar.dataset.sidebarOpen !== 'true');
    });

    closeButtons.forEach((button) => {
        button.addEventListener('click', () => setOpen(false));
    });

    backdrop.addEventListener('click', () => setOpen(false));

    panel.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => setOpen(false));
    });

    panel.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab' || sidebar.dataset.sidebarOpen !== 'true') {
            return;
        }

        const focusable = [...panel.querySelectorAll(focusableSelector)];
        const first = focusable[0];
        const last = focusable.at(-1);

        if (!first || !last) {
            return;
        }

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.dataset.sidebarOpen === 'true') {
            setOpen(false);
        }
    });

    const handleViewportChange = () => setOpen(false, false);

    if (typeof mobileQuery.addEventListener === 'function') {
        mobileQuery.addEventListener('change', handleViewportChange);
    } else {
        mobileQuery.addListener(handleViewportChange);
    }

    setOpen(false, false);
};

initialiseSidebar();
