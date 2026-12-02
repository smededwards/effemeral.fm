/**
 * Give submitted forms a clear pending state without changing no-JavaScript behaviour.
 */
document.querySelectorAll('form[method="POST"], form[method="post"]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }

        form.setAttribute('aria-busy', 'true');

        form.querySelectorAll('button[type="submit"]').forEach((button) => {
            button.disabled = true;
            button.dataset.originalLabel = button.textContent;
            button.textContent = 'Working…';
        });
    });
});
