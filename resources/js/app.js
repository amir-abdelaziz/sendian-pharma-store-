// Small progressive enhancements. Every workflow works without this file.

// Deliberate confirmation for destructive or irreversible actions: <form data-confirm="…">
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') return;
    event.preventDefault();
    const dialog = document.getElementById('confirm-dialog');
    if (!dialog) {
        if (window.confirm(form.dataset.confirm)) { form.dataset.confirmed = '1'; form.requestSubmit(event.submitter ?? undefined); }
        return;
    }
    dialog.querySelector('[data-confirm-message]').textContent = form.dataset.confirm;
    const ok = dialog.querySelector('[data-confirm-ok]');
    ok.textContent = form.dataset.confirmLabel || ok.dataset.default;
    ok.className = 'btn ' + (form.dataset.confirmTone === 'primary' ? 'btn-primary' : 'btn-danger');
    const submitter = event.submitter;
    dialog.onclose = () => {
        if (dialog.returnValue === 'ok') {
            form.dataset.confirmed = '1';
            form.requestSubmit(submitter ?? undefined);
        } else if (submitter) {
            submitter.focus();
        }
    };
    dialog.returnValue = '';
    dialog.showModal();
});

// Copy buttons: <button data-copy="text">
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
    } catch {
        const area = document.createElement('textarea');
        area.value = button.dataset.copy;
        document.body.append(area);
        area.select();
        document.execCommand('copy');
        area.remove();
    }
    const status = button.querySelector('[data-copy-status]') ?? button;
    const original = status.textContent;
    status.textContent = button.dataset.copied || 'Copied';
    setTimeout(() => { status.textContent = original; }, 1800);
});

// Dialog openers: <button data-open-dialog="id">
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-open-dialog]');
    if (opener) document.getElementById(opener.dataset.openDialog)?.showModal();
    const closer = event.target.closest('[data-close-dialog]');
    if (closer) closer.closest('dialog')?.close();
});

// Prevent accidental double submission of ordinary forms.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.hasAttribute('wire:submit')) return;
    if (form.dataset.submitting === '1') { event.preventDefault(); return; }
    form.dataset.submitting = '1';
    form.setAttribute('aria-busy', 'true');
    setTimeout(() => { form.dataset.submitting = '0'; form.removeAttribute('aria-busy'); }, 8000);
});

// Drag to reorder product photos (buttons remain the keyboard path).
document.querySelectorAll('[data-sortable]').forEach((list) => {
    let dragged = null;
    list.querySelectorAll('[draggable="true"]').forEach((item) => {
        item.addEventListener('dragstart', () => { dragged = item; item.classList.add('opacity-50'); });
        item.addEventListener('dragend', () => { item.classList.remove('opacity-50'); dragged = null; });
        item.addEventListener('dragover', (e) => {
            e.preventDefault();
            if (!dragged || dragged === item) return;
            const rect = item.getBoundingClientRect();
            const before = (e.clientX - rect.left) / rect.width < 0.5;
            const rtl = getComputedStyle(list).direction === 'rtl';
            item.parentNode.insertBefore(dragged, before !== rtl ? item : item.nextSibling);
        });
    });
    list.addEventListener('drop', (e) => {
        e.preventDefault();
        const form = document.getElementById(list.dataset.sortable);
        if (!form) return;
        form.querySelectorAll('input[name="order[]"]').forEach((i) => i.remove());
        list.querySelectorAll('[data-image-id]').forEach((el) => {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = 'order[]'; input.value = el.dataset.imageId;
            form.append(input);
        });
        form.requestSubmit();
    });
});
