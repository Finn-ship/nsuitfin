document.querySelectorAll('[data-copy-code]').forEach((button) => {
    button.addEventListener('click', async () => {
        const code = button.dataset.copyCode || '';
        const status = button.parentElement.querySelector('[data-copy-status]');

        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(code);
            } else {
                const field = document.createElement('textarea');
                field.value = code;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                const copied = document.execCommand('copy');
                document.body.removeChild(field);
                if (!copied) {
                    throw new Error('Clipboard unavailable');
                }
            }
            if (status) {
                status.textContent = 'Copié';
            }
        } catch (error) {
            if (status) {
                status.textContent = 'Copie impossible';
            }
        }
    });
});
