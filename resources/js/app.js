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

const expenseKeyModal = document.querySelector('[data-expense-key-modal]');

if (expenseKeyModal) {
    const availableFilters = expenseKeyModal.querySelector('[data-available-filters]');
    const availableRows = expenseKeyModal.querySelector('[data-available-expenses]');
    const availablePagination = expenseKeyModal.querySelector('[data-available-pagination]');
    const selectAll = expenseKeyModal.querySelector('[data-select-all-expenses]');
    const selectedCount = expenseKeyModal.querySelector('[data-selected-expense-count]');
    const bulkAssignForm = expenseKeyModal.querySelector('[data-bulk-assign-form]');
    const assignConfirmation = expenseKeyModal.querySelector('[data-assign-confirmation]');
    const selectedExpenseIds = new Set();
    let availableRequestController;
    let selectionLimitReached = false;

    const syncSelectedExpenses = () => {
        availableRows.querySelectorAll('.available-expense-checkbox').forEach((checkbox) => {
            checkbox.checked = selectedExpenseIds.has(checkbox.value);
        });
        const visibleCheckboxes = [...availableRows.querySelectorAll('.available-expense-checkbox')];
        selectAll.checked = visibleCheckboxes.length > 0 && visibleCheckboxes.every((checkbox) => checkbox.checked);
        selectedCount.textContent = String(selectedExpenseIds.size);
    };

    const loadAvailableExpenses = async (url = null) => {
        availableRequestController?.abort();
        availableRequestController = new AbortController();
        expenseKeyModal.classList.add('is-loading');

        try {
            const query = new URLSearchParams(new FormData(availableFilters));
            const requestUrl = url || `${expenseKeyModal.dataset.availableUrl}?${query.toString()}`;
            const response = await fetch(requestUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: availableRequestController.signal,
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not load available expenses.');
            }

            availableRows.innerHTML = result.expensesHtml;
            availablePagination.innerHTML = result.paginationHtml;
            syncSelectedExpenses();
        } catch (error) {
            if (error.name !== 'AbortError') {
                availableRows.innerHTML = '<tr><td colspan="7" class="expense-key-loading">Could not load expenses. Please try again.</td></tr>';
                toast.fire({ icon: 'error', title: error.message || 'Could not load available expenses.' });
            }
        } finally {
            expenseKeyModal.classList.remove('is-loading');
        }
    };

    document.querySelector('[data-open-expense-modal]')?.addEventListener('click', () => {
        expenseKeyModal.showModal();
        loadAvailableExpenses();
    });

    expenseKeyModal.querySelectorAll('[data-close-expense-modal]').forEach((button) => {
        button.addEventListener('click', () => expenseKeyModal.close());
    });

    expenseKeyModal.querySelector('[data-cancel-assign]')?.addEventListener('click', () => assignConfirmation.close('cancel'));
    expenseKeyModal.querySelector('[data-confirm-assign]')?.addEventListener('click', () => assignConfirmation.close('confirm'));

    const confirmExpenseAssignment = () => new Promise((resolve) => {
        assignConfirmation.addEventListener('close', () => {
            resolve(assignConfirmation.returnValue === 'confirm');
        }, { once: true });
        assignConfirmation.showModal();
    });

    expenseKeyModal.addEventListener('click', (event) => {
        if (event.target === expenseKeyModal) {
            expenseKeyModal.close();
        }
    });

    availableFilters.addEventListener('submit', (event) => {
        event.preventDefault();
        loadAvailableExpenses();
    });

    availablePagination.addEventListener('click', (event) => {
        const link = event.target.closest('[data-available-page]');
        if (!link || link.getAttribute('aria-disabled') === 'true') return;

        event.preventDefault();
        loadAvailableExpenses(link.href);
    });

    availableRows.addEventListener('change', (event) => {
        const checkbox = event.target.closest('.available-expense-checkbox');
        if (!checkbox) return;

        if (checkbox.checked) {
            if (selectedExpenseIds.size >= 100) {
                checkbox.checked = false;
                toast.fire({ icon: 'error', title: 'You can assign up to 100 expenses at a time.' });
                return;
            }
            selectedExpenseIds.add(checkbox.value);
        } else {
            selectedExpenseIds.delete(checkbox.value);
        }
        syncSelectedExpenses();
    });

    selectAll.addEventListener('change', () => {
        selectionLimitReached = false;
        availableRows.querySelectorAll('.available-expense-checkbox').forEach((checkbox) => {
            if (selectAll.checked) {
                if (selectedExpenseIds.size >= 100 && !selectedExpenseIds.has(checkbox.value)) {
                    selectionLimitReached = true;
                    checkbox.checked = false;
                    return;
                }
                selectedExpenseIds.add(checkbox.value);
            } else {
                selectedExpenseIds.delete(checkbox.value);
            }
        });
        syncSelectedExpenses();
        if (selectionLimitReached) {
            toast.fire({ icon: 'error', title: 'You can assign up to 100 expenses at a time.' });
        }
    });

    bulkAssignForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (selectedExpenseIds.size === 0) {
            toast.fire({ icon: 'error', title: 'Select at least one expense to assign.' });
            return;
        }

        if (!await confirmExpenseAssignment()) return;

        const submitButton = bulkAssignForm.querySelector('button[type="submit"]');
        submitButton.disabled = true;
        submitButton.classList.add('is-loading');

        try {
            const payload = new FormData();
            payload.append('_token', bulkAssignForm.querySelector('input[name="_token"]').value);
            selectedExpenseIds.forEach((id) => payload.append('expense_ids[]', id));
            const response = await fetch(`${expenseKeyModal.dataset.assignUrl}${window.location.search}`, {
                method: 'POST',
                body: payload,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || 'Could not assign these expenses.');
            }

            updateAssignedExpenseContent(result);
            selectedExpenseIds.clear();
            syncSelectedExpenses();
            expenseKeyModal.close();
            toast.fire({ icon: 'success', title: result.message });
        } catch (error) {
            toast.fire({ icon: 'error', title: error.message || 'Could not assign these expenses.' });
        } finally {
            submitButton.disabled = false;
            submitButton.classList.remove('is-loading');
        }
    });
}

const updateAssignedExpenseContent = (result) => {
    const assignedContent = document.querySelector('#assigned-expenses-content');
    if (!assignedContent) return;

    assignedContent.innerHTML = result.assignedExpensesHtml;
    document.querySelector('[data-expense-count]').textContent = result.expenseCount;
    document.querySelector('[data-expense-total]').textContent = `৳ ${Number(result.totalNet).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
};

document.querySelector('#assigned-expenses-content')?.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-remove-expense-form]');
    if (!form) return;

    event.preventDefault();
    const confirmation = await Swal.fire({
        title: 'Remove expense from this key?',
        text: 'The expense itself will remain in your expenses.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Remove from key',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        customClass: { popup: 'app-swal-popup', confirmButton: 'app-swal-confirm', cancelButton: 'app-swal-cancel' },
        buttonsStyling: false,
    });
    if (!confirmation.isConfirmed) return;

    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;

    try {
        const response = await fetch(`${form.action}${window.location.search}`, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value || '',
            },
        });
        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.message || 'Could not remove this expense from the key.');
        }

        updateAssignedExpenseContent(result);
        toast.fire({ icon: 'success', title: result.message });
    } catch (error) {
        button.disabled = false;
        toast.fire({ icon: 'error', title: error.message || 'Could not remove this expense from the key.' });
    }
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

    if (isExpanded) {
        settingsSubmenu.classList.remove('is-open');

        const hideSubmenu = (event) => {
            if (event && (event.target !== settingsSubmenu || event.propertyName !== 'max-height')) return;
            settingsSubmenu.removeEventListener('transitionend', hideSubmenu);
            if (settingsToggle.getAttribute('aria-expanded') === 'false') {
                settingsSubmenu.hidden = true;
            }
        };

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            hideSubmenu();
        } else {
            settingsSubmenu.addEventListener('transitionend', hideSubmenu);
        }
    } else {
        settingsSubmenu.hidden = false;
        requestAnimationFrame(() => {
            if (settingsToggle.getAttribute('aria-expanded') === 'true') {
                settingsSubmenu.classList.add('is-open');
            }
        });
    }
});

sidebar?.querySelectorAll('.side-nav a').forEach((link) => {
    link.addEventListener('click', () => {
        sidebarToggle?.setAttribute('aria-expanded', 'false');
        sidebarToggle?.setAttribute('aria-label', 'Open navigation menu');
        sidebar?.classList.remove('is-expanded');
    });
});
const expenseFilterDialog = document.querySelector('#expense-advanced-filters');
const openExpenseFilterButton = document.querySelector('[data-open-expense-filters]');
const closeExpenseFilterButton = expenseFilterDialog?.querySelector('[data-close-expense-filters]');

openExpenseFilterButton?.addEventListener('click', () => {
    expenseFilterDialog?.showModal();
});

closeExpenseFilterButton?.addEventListener('click', () => {
    expenseFilterDialog?.close();
});

expenseFilterDialog?.addEventListener('click', (event) => {
    if (event.target === expenseFilterDialog) {
        expenseFilterDialog.close();
    }
});

document.querySelectorAll('[data-reset-expense-filters]').forEach((button) => {
    button.addEventListener('click', () => {
        window.location.assign(button.dataset.resetUrl);
    });
});

const restoreConfirmation = document.querySelector('[data-restore-confirmation]');
const restoreSubmitButton = document.querySelector('[data-restore-submit]');

restoreConfirmation?.addEventListener('change', () => {
    if (restoreSubmitButton) {
        restoreSubmitButton.disabled = !restoreConfirmation.checked;
    }
});

if (restoreConfirmation && restoreSubmitButton) {
    restoreSubmitButton.disabled = !restoreConfirmation.checked;
}
