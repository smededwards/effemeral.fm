import './catalogue-selection';
import './catalogue-playlist-destination';
import './playlist-album-selection';
import './playlist-album-order';
import './confirmations';
import './form-feedback';
import './playlist-preferences';
import './sidebar';
import './theme';

document.querySelectorAll('[data-listening-window-dial]').forEach((dial) => {
    const input = dial.querySelector('input[type="range"]');
    const hiddenInput = dial.querySelector('input[type="hidden"][name="listened_within"]');
    const output = dial.querySelector('output');
    const values = JSON.parse(dial.dataset.values || '[]');
    const options = [...dial.querySelectorAll('[data-window-option]')];
    const labels = options.map((item) => item.textContent);
    const submitTarget = document.querySelector(`[data-listening-window-target="${dial.id}"]`);

    if (!input || !hiddenInput || !output || values.length === 0) {
        return;
    }

    const updateDial = () => {
        const index = Number(input.value);
        hiddenInput.value = values[index] || values[0];
        if (submitTarget) {
            submitTarget.value = hiddenInput.value;
        }
        output.textContent = labels[index] || labels[0];
        input.setAttribute('aria-valuetext', output.textContent);
        options.forEach((option, optionIndex) => {
            option.classList.toggle('is-selected', optionIndex === index);
        });
    };

    input.addEventListener('input', updateDial);
    updateDial();
});

document.querySelectorAll('[data-playlist-name-editor]').forEach((editor) => {
    const display = editor.querySelector('[data-playlist-name-display]');
    const form = editor.querySelector('[data-playlist-name-form]');
    const editButton = document.querySelector('[data-playlist-name-edit]');
    const cancelButton = editor.querySelector('[data-playlist-name-cancel]');

    if (!display || !form || !editButton || !cancelButton) {
        return;
    }

    editButton.addEventListener('click', () => {
        display.classList.add('hidden');
        form.classList.remove('hidden');
        form.querySelector('input')?.focus();
    });

    cancelButton.addEventListener('click', () => {
        form.classList.add('hidden');
        display.classList.remove('hidden');
    });
});
