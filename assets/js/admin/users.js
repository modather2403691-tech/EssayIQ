const usersTable = document.getElementById('usersTable');
const userSearch = document.getElementById('userSearch');
const roleFilter = document.getElementById('roleFilter');
const statusFilter = document.getElementById('statusFilter');
const userRows = () => [...usersTable.querySelectorAll('tbody tr')];
const actionUrl = usersTable.dataset.actionUrl;
const csrfToken = usersTable.dataset.csrfToken;

const userModal = document.getElementById('userModal');
const actionModal = document.getElementById('actionModal');
const addUserModal = document.getElementById('addUserModal');
const addUserForm = document.getElementById('addUserForm');
const addUserError = document.getElementById('addUserError');
const newRole = document.getElementById('newRole');
const roleSelectWrap = document.getElementById('roleSelectWrap');
let lastClickedButton = null;
let pendingAction = null;

function openModal(modal, trigger) {
    lastClickedButton = trigger;
    modal.hidden = false;
    modal.querySelector('.ieg-modal-close')?.focus();
}

function closeModal(modal) {
    modal.hidden = true;
    pendingAction = null;
    if (lastClickedButton && document.contains(lastClickedButton)) lastClickedButton.focus();
}

function applyFilters() {
    const query = userSearch.value.toLowerCase().trim();
    const role = roleFilter.value;
    const status = statusFilter.value;
    let visibleCount = 0;

    userRows().forEach(row => {
        const matches = (row.dataset.name + ' ' + row.dataset.email).toLowerCase().includes(query) &&
            (role === 'All' || row.dataset.role === role) &&
            (status === 'All' || row.dataset.status === status);
        row.hidden = !matches;
        if (matches) visibleCount += 1;
    });
    document.getElementById('noUsersMessage').style.display = visibleCount ? 'none' : 'block';
}

async function sendAction(values) {
    const body = new URLSearchParams({ ...values, csrf_token: csrfToken });
    const response = await fetch(actionUrl, {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'The request could not be completed.');
    return result;
}

function bindUserRow(row) {
    const viewButton = row.querySelector('.view-user-btn');
    const roleButton = row.querySelector('.change-role-btn');
    const statusButton = row.querySelector('.toggle-status-btn');

    viewButton.addEventListener('click', () => {
        document.getElementById('detailId').textContent = row.dataset.id;
        document.getElementById('detailName').textContent = row.dataset.name;
        document.getElementById('detailEmail').textContent = row.dataset.email;
        document.getElementById('detailRole').textContent = row.dataset.role;
        document.getElementById('detailStatus').textContent = row.dataset.status;
        openModal(userModal, viewButton);
    });

    roleButton.addEventListener('click', () => {
        pendingAction = { type: 'role', row };
        document.getElementById('actionModalTitle').textContent = 'Change User Role';
        document.getElementById('actionDescription').textContent =
            'Choose the new role for ' + row.dataset.name + '.';
        roleSelectWrap.hidden = false;
        newRole.value = row.dataset.role;
        openModal(actionModal, roleButton);
    });

    statusButton.addEventListener('click', () => {
        const nextStatus = row.dataset.status === 'Active' ? 'Inactive' : 'Active';
        const verb = nextStatus === 'Active' ? 'Activate' : 'Deactivate';
        pendingAction = { type: 'status', row, nextStatus };
        document.getElementById('actionModalTitle').textContent = verb + ' Account';
        document.getElementById('actionDescription').textContent =
            'Are you sure you want to ' + verb.toLowerCase() + ' the account of ' + row.dataset.name + '?';
        roleSelectWrap.hidden = true;
        openModal(actionModal, statusButton);
    });
}

userSearch.addEventListener('input', applyFilters);
roleFilter.addEventListener('change', applyFilters);
statusFilter.addEventListener('change', applyFilters);

document.getElementById('addUserButton').addEventListener('click', function () {
    addUserForm.reset();
    addUserError.hidden = true;
    openModal(addUserModal, this);
    document.getElementById('userName').focus();
});
document.getElementById('closeAddUser').addEventListener('click', () => closeModal(addUserModal));
document.getElementById('cancelAddUser').addEventListener('click', () => closeModal(addUserModal));

addUserForm.addEventListener('submit', async event => {
    event.preventDefault();
    addUserError.hidden = true;
    if (!addUserForm.reportValidity()) return;

    const submitButton = addUserForm.querySelector('[type="submit"]');
    submitButton.disabled = true;
    try {
        await sendAction({
            action: 'create',
            name: document.getElementById('userName').value.trim(),
            email: document.getElementById('userEmail').value.trim().toLowerCase(),
            password: document.getElementById('userPassword').value,
            role: document.getElementById('userRole').value,
            status: document.getElementById('userStatus').value
        });
        window.location.reload();
    } catch (error) {
        addUserError.textContent = error.message;
        addUserError.hidden = false;
    } finally {
        submitButton.disabled = false;
    }
});

document.getElementById('confirmAction').addEventListener('click', async event => {
    if (!pendingAction) return;
    const button = event.currentTarget;
    const { type, row, nextStatus } = pendingAction;
    const role = type === 'role' ? newRole.value : '';
    if (type === 'role' && role === row.dataset.role) {
        closeModal(actionModal);
        return;
    }

    button.disabled = true;
    try {
        await sendAction({
            action: type,
            user_id: row.dataset.id,
            role,
            status: nextStatus || ''
        });
        window.location.reload();
    } catch (error) {
        document.getElementById('actionDescription').textContent = error.message;
    } finally {
        button.disabled = false;
    }
});

document.getElementById('closeUserModal').addEventListener('click', () => closeModal(userModal));
document.getElementById('modalDone').addEventListener('click', () => closeModal(userModal));
document.getElementById('closeActionModal').addEventListener('click', () => closeModal(actionModal));
document.getElementById('cancelAction').addEventListener('click', () => closeModal(actionModal));

[userModal, actionModal, addUserModal].forEach(modal => {
    modal.addEventListener('click', event => {
        if (event.target === modal) closeModal(modal);
    });
    modal.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const focusable = [...modal.querySelectorAll(
            'button:not([disabled]), input:not([disabled]), select:not([disabled])'
        )].filter(element => element.getClientRects().length > 0);
        if (!focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
});

document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    if (!actionModal.hidden) closeModal(actionModal);
    else if (!addUserModal.hidden) closeModal(addUserModal);
    else if (!userModal.hidden) closeModal(userModal);
});

userRows().forEach(bindUserRow);
applyFilters();
