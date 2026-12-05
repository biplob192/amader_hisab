import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

const toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3200,
    timerProgressBar: true,
    customClass: { popup: 'app-swal-toast' },
});

document.querySelectorAll('[data-swal-toast]').forEach((message) => {
    toast.fire({
        icon: message.dataset.swalToast || 'success',
        title: message.textContent.trim(),
    });
});

document.querySelectorAll('form[data-loading-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const button = form.querySelector('button[type="submit"]');
        const label = button?.querySelector('.button-label');
        const spinner = button?.querySelector('.button-spinner');

        if (!button || !label || !spinner) return;

        button.disabled = true;
        label.textContent = button.dataset.loadingLabel || 'Loading...';
        spinner.classList.add('is-visible');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json();

            if (!response.ok) {
                toast.fire({ icon: 'error', title: result.message || 'The request could not be completed.' });
            }
        } catch {
            toast.fire({ icon: 'error', title: 'Windows Explorer could not be opened.' });
        } finally {
            button.disabled = false;
            label.textContent = 'Open in Windows Explorer';
            spinner.classList.remove('is-visible');
        }
    });
});

document.querySelectorAll('form[data-swal-confirm]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        if (form.dataset.confirmed === 'true') return;

        event.preventDefault();

        const result = await Swal.fire({
            title: form.dataset.swalTitle || 'Are you sure?',
            text: form.dataset.swalText || 'This action cannot be undone.',
            icon: form.dataset.swalIcon || 'warning',
            showCancelButton: true,
            confirmButtonText: form.dataset.swalConfirm,
            cancelButtonText: 'Cancel',
            reverseButtons: true,
            focusCancel: true,
            customClass: {
                popup: 'app-swal-popup',
                confirmButton: 'app-swal-confirm',
                cancelButton: 'app-swal-cancel',
            },
            buttonsStyling: false,
        });

        if (result.isConfirmed) {
            form.dataset.confirmed = 'true';
            form.requestSubmit();
        }
    });
});

document.querySelectorAll('[data-dashboard-feature-form]').forEach((form) => {
    const toggle = form.querySelector('.toggle-switch-input');
    const status = form.querySelector('.dashboard-feature-status');

    toggle?.addEventListener('change', async () => {
        const previousValue = !toggle.checked;
        const formData = new FormData(form);
        formData.set('enabled', toggle.checked ? '1' : '0');
        toggle.disabled = true;
        status.textContent = 'Saving...';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not save this preference.');
            }

            status.textContent = toggle.checked ? 'On' : 'Off';
        } catch (error) {
            toggle.checked = previousValue;
            status.textContent = 'Could not save';
            toast.fire({ icon: 'error', title: error.message || 'Could not save this preference.' });
        } finally {
            toggle.disabled = false;
        }
    });
});

document.querySelectorAll('[data-expense-key-status-form]').forEach((form) => {
    const toggle = form.querySelector('.toggle-switch-input');
    const status = form.querySelector('[data-status-label]');

    toggle?.addEventListener('change', async () => {
        const previousValue = !toggle.checked;
        const formData = new FormData(form);
        formData.set('status', toggle.checked ? '1' : '0');
        toggle.disabled = true;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value || '',
                },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not update this expense key.');
            }

            status.textContent = toggle.checked ? 'Active' : 'Inactive';
            status.toggleAttribute('style', !toggle.checked);
            if (!toggle.checked) {
                status.style.background = '#f1f2f1';
                status.style.color = '#788178';
            }
            toast.fire({ icon: 'success', title: result.message || 'Expense key status updated.' });
        } catch (error) {
            toggle.checked = previousValue;
            toast.fire({ icon: 'error', title: error.message || 'Could not update this expense key.' });
        } finally {
            toggle.disabled = false;
        }
    });
});

const sidebar = document.querySelector('.sidebar');
const sidebarToggle = sidebar?.querySelector('.sidebar-toggle');
const settingsToggle = sidebar?.querySelector('.nav-group-toggle');
const settingsSubmenu = sidebar?.querySelector('#settings-submenu');

sidebarToggle?.addEventListener('click', () => {
    const isExpanded = sidebarToggle.getAttribute('aria-expanded') === 'true';

    sidebarToggle.setAttribute('aria-expanded', String(!isExpanded));
    sidebarToggle.setAttribute('aria-label', isExpanded ? 'Open navigation menu' : 'Close navigation menu');
    sidebar?.classList.toggle('is-expanded', !isExpanded);
});

settingsToggle?.addEventListener('click', () => {
    const isExpanded = settingsToggle.getAttribute('aria-expanded') === 'true';

    settingsToggle.setAttribute('aria-expanded', String(!isExpanded));
    settingsSubmenu.hidden = isExpanded;
});

sidebar?.querySelectorAll('.side-nav a').forEach((link) => {
    link.addEventListener('click', () => {
        sidebarToggle?.setAttribute('aria-expanded', 'false');
        sidebarToggle?.setAttribute('aria-label', 'Open navigation menu');
        sidebar?.classList.remove('is-expanded');
    });
});
