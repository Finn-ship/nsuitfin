document.querySelectorAll('[data-bulk-selection]').forEach((container) => {
    const toggle = container.querySelector('[data-selection-toggle]');
    const action = container.querySelector('[data-selection-action]');
    const countLabel = container.querySelector('[data-selection-count]');
    const table = container.querySelector('[data-selection-table]');
    const minimum = Math.max(1, Number.parseInt(container.dataset.selectionMinimum || '2', 10) || 2);

    if (!toggle || !action || !countLabel || !table) {
        return;
    }

    const columns = table.querySelectorAll('.bulk-selection__column');
    const checkboxes = table.querySelectorAll('[data-selection-item]');

    const updateSelection = () => {
        const selectedCount = table.querySelectorAll('[data-selection-item]:checked').length;
        const canAnalyze = selectedCount >= minimum;
        action.hidden = !canAnalyze;
        action.disabled = !canAnalyze;
        countLabel.textContent = selectedCount > 0
            ? `${selectedCount} exercice${selectedCount > 1 ? 's' : ''} sélectionné${selectedCount > 1 ? 's' : ''}`
            : '';
    };

    toggle.addEventListener('click', () => {
        const selecting = toggle.getAttribute('aria-pressed') !== 'true';
        toggle.setAttribute('aria-pressed', selecting ? 'true' : 'false');
        toggle.textContent = selecting ? 'Annuler la sélection' : 'Sélectionner';
        columns.forEach((column) => {
            column.hidden = !selecting;
        });

        if (!selecting) {
            checkboxes.forEach((checkbox) => {
                checkbox.checked = false;
            });
        }

        updateSelection();
    });

    checkboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', updateSelection);
    });
});
