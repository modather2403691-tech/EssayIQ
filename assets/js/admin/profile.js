const profileAvatar = document.getElementById('profileAvatar');
const actionUrl = profileAvatar.dataset.actionUrl;
const csrfToken = profileAvatar.dataset.csrfToken;
const photoInput = document.getElementById('profilePhotoInput');
const editProfileModal = document.getElementById('editProfileModal');
const passwordModal = document.getElementById('changePasswordModal');
const editProfileForm = document.getElementById('editProfileForm');
const passwordForm = document.getElementById('changePasswordForm');
const twoFactorSettings = document.getElementById('twoFactorSettings');
let lastFocus = null;

function initialsFor(name) {
    return name.trim().split(/\s+/).slice(0, 2)
        .map(part => part.charAt(0).toUpperCase()).join('') || 'A';
}

function renderPhoto(url) {
    const image = document.getElementById('profileAvatarImage');
    const initials = document.getElementById('profileAvatarInitials');
    const name = document.getElementById('profileName').textContent.trim();
    profileAvatar.dataset.photoUrl = url || '';
    if (url) {
        image.onload = () => {
            image.hidden = false;
            image.classList.add('is-visible');
            initials.hidden = true;
            initials.classList.add('is-hidden');
        };
        image.onerror = () => renderPhoto('');
        image.src = url;
        image.hidden = false;
        if (image.complete && image.naturalWidth > 0) image.onload();
    } else {
        image.onload = null;
        image.onerror = null;
        image.removeAttribute('src');
        image.hidden = true;
        image.classList.remove('is-visible');
        initials.hidden = false;
        initials.classList.remove('is-hidden');
        initials.textContent = initialsFor(name);
    }
    document.getElementById('removePhotoBtn').hidden = !url;
    if (window.iegRefreshAdminNavbar) window.iegRefreshAdminNavbar(url || '', name);
}

async function postProfileAction(values) {
    const body = new URLSearchParams({ ...values, csrf_token: csrfToken });
    const response = await fetch(actionUrl, { method: 'POST', headers: { 'Accept': 'application/json' }, body });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'The request could not be completed.');
    return result;
}

async function uploadPhoto(file) {
    const body = new FormData();
    body.append('action', 'upload_photo');
    body.append('csrf_token', csrfToken);
    body.append('photo', file);
    const response = await fetch(actionUrl, { method: 'POST', headers: { 'Accept': 'application/json' }, body });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'The photo could not be saved.');
    return result;
}

async function postTwoFactorAction(values) {
    const body = new URLSearchParams({ ...values, csrf_token: twoFactorSettings.dataset.csrfToken });
    const response = await fetch(twoFactorSettings.dataset.actionUrl, {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'The two-factor request could not be completed.');
    return result;
}

renderPhoto(profileAvatar.dataset.photoUrl);
document.getElementById('changePhotoBtn').addEventListener('click', () => photoInput.click());
document.getElementById('removePhotoBtn').addEventListener('click', async () => {
    if (!confirm('Remove your profile picture?')) return;
    try {
        await postProfileAction({ action: 'remove_photo' });
        renderPhoto('');
    } catch (error) {
        alert(error.message);
    }
});

photoInput.addEventListener('change', async function () {
    const file = this.files && this.files[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
        alert('Choose a JPG, PNG, or WebP image under 2 MB.');
        this.value = '';
        return;
    }
    try {
        const result = await uploadPhoto(file);
        renderPhoto(result.photo_url);
    } catch (error) {
        alert(error.message);
    }
    this.value = '';
});

const twoFactorSetupPanel = document.getElementById('twoFactorSetupPanel');
const twoFactorStartForm = document.getElementById('twoFactorStartForm');
const twoFactorCodeSetup = document.getElementById('twoFactorCodeSetup');
const twoFactorSetupError = document.getElementById('twoFactorSetupError');
const twoFactorManualKey = document.getElementById('twoFactorManualKey');
const twoFactorDisablePanel = document.getElementById('twoFactorDisablePanel');
const twoFactorDisableForm = document.getElementById('twoFactorDisableForm');
const twoFactorDisableError = document.getElementById('twoFactorDisableError');
const twoFactorRecoveryPanel = document.getElementById('twoFactorRecoveryPanel');

function showTwoFactorError(element, error) {
    element.textContent = error.message;
    element.hidden = false;
}

function resetTwoFactorSetup() {
    twoFactorSetupPanel.hidden = true;
    twoFactorStartForm.hidden = false;
    twoFactorStartForm.reset();
    twoFactorCodeSetup.hidden = true;
    document.getElementById('twoFactorConfirmForm').reset();
    twoFactorManualKey.textContent = '';
    twoFactorSetupError.hidden = true;
}

document.getElementById('startTwoFactorBtn').addEventListener('click', () => {
    twoFactorDisablePanel.hidden = true;
    twoFactorRecoveryPanel.hidden = true;
    twoFactorSetupPanel.hidden = false;
    twoFactorSetupError.hidden = true;
    document.getElementById('twoFactorSetupPassword').focus();
});

twoFactorStartForm.addEventListener('submit', async event => {
    event.preventDefault();
    twoFactorSetupError.hidden = true;
    const button = twoFactorStartForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
        const result = await postTwoFactorAction({
            action: 'start',
            current_password: document.getElementById('twoFactorSetupPassword').value
        });
        twoFactorManualKey.textContent = result.manual_key;
        twoFactorStartForm.reset();
        twoFactorStartForm.hidden = true;
        twoFactorCodeSetup.hidden = false;
        document.getElementById('twoFactorSetupCode').focus();
    } catch (error) {
        showTwoFactorError(twoFactorSetupError, error);
    } finally {
        button.disabled = false;
    }
});

async function cancelTwoFactorSetup() {
    try {
        await postTwoFactorAction({ action: 'cancel_setup' });
        resetTwoFactorSetup();
    } catch (error) {
        showTwoFactorError(twoFactorSetupError, error);
    }
}

document.getElementById('cancelTwoFactorSetup').addEventListener('click', cancelTwoFactorSetup);
document.getElementById('cancelTwoFactorCodeSetup').addEventListener('click', cancelTwoFactorSetup);

document.getElementById('twoFactorConfirmForm').addEventListener('submit', async event => {
    event.preventDefault();
    twoFactorSetupError.hidden = true;
    const button = event.currentTarget.querySelector('[type="submit"]');
    button.disabled = true;
    try {
        const result = await postTwoFactorAction({
            action: 'confirm',
            code: document.getElementById('twoFactorSetupCode').value.trim()
        });
        const status = document.getElementById('twoFactorStatus');
        status.textContent = 'Enabled';
        status.classList.remove('ieg-badge-warning');
        status.classList.add('ieg-badge-success');
        twoFactorSettings.dataset.enabled = 'true';
        document.getElementById('startTwoFactorBtn').hidden = true;
        document.getElementById('disableTwoFactorBtn').hidden = false;
        twoFactorSetupPanel.hidden = true;
        twoFactorCodeSetup.hidden = true;
        twoFactorManualKey.textContent = '';
        const list = document.getElementById('twoFactorRecoveryCodes');
        list.replaceChildren(...result.recovery_codes.map(code => {
            const item = document.createElement('li');
            item.textContent = code;
            return item;
        }));
        twoFactorRecoveryPanel.hidden = false;
        document.getElementById('twoFactorSetupCode').value = '';
    } catch (error) {
        showTwoFactorError(twoFactorSetupError, error);
    } finally {
        button.disabled = false;
    }
});

document.getElementById('acknowledgeRecoveryCodes').addEventListener('click', () => {
    document.getElementById('twoFactorRecoveryCodes').replaceChildren();
    twoFactorRecoveryPanel.hidden = true;
});

document.getElementById('disableTwoFactorBtn').addEventListener('click', () => {
    twoFactorSetupPanel.hidden = true;
    twoFactorRecoveryPanel.hidden = true;
    twoFactorDisablePanel.hidden = false;
    twoFactorDisableError.hidden = true;
    document.getElementById('twoFactorDisablePassword').focus();
});

document.getElementById('cancelTwoFactorDisable').addEventListener('click', () => {
    twoFactorDisablePanel.hidden = true;
    twoFactorDisableForm.reset();
    twoFactorDisableError.hidden = true;
});

twoFactorDisableForm.addEventListener('submit', async event => {
    event.preventDefault();
    twoFactorDisableError.hidden = true;
    const button = twoFactorDisableForm.querySelector('[type="submit"]');
    button.disabled = true;
    try {
        const result = await postTwoFactorAction({
            action: 'disable',
            current_password: document.getElementById('twoFactorDisablePassword').value,
            code: document.getElementById('twoFactorDisableCode').value.trim()
        });
        const status = document.getElementById('twoFactorStatus');
        status.textContent = 'Not Configured';
        status.classList.remove('ieg-badge-success');
        status.classList.add('ieg-badge-warning');
        twoFactorSettings.dataset.enabled = 'false';
        document.getElementById('startTwoFactorBtn').hidden = false;
        document.getElementById('disableTwoFactorBtn').hidden = true;
        twoFactorDisablePanel.hidden = true;
        twoFactorDisableForm.reset();
        alert(result.message);
    } catch (error) {
        showTwoFactorError(twoFactorDisableError, error);
    } finally {
        button.disabled = false;
    }
});

function openModal(modal, trigger) {
    lastFocus = trigger;
    modal.hidden = false;
    modal.querySelector('input')?.focus();
}

function closeModal(modal) {
    modal.hidden = true;
    if (lastFocus) lastFocus.focus();
}

document.getElementById('editProfileBtn').addEventListener('click', function () {
    document.getElementById('editName').value = document.getElementById('profileName').textContent.trim();
    document.getElementById('editEmail').value = document.getElementById('profileEmail').textContent.trim();
    document.getElementById('editDepartment').value = document.getElementById('profileDepartment').textContent.trim();
    openModal(editProfileModal, this);
});
document.getElementById('closeEditProfile').addEventListener('click', () => closeModal(editProfileModal));
editProfileModal.addEventListener('click', event => {
    if (event.target === editProfileModal) closeModal(editProfileModal);
});

editProfileForm.addEventListener('submit', async event => {
    event.preventDefault();
    const saveButton = editProfileForm.querySelector('[type="submit"]');
    saveButton.disabled = true;
    try {
        await postProfileAction({
            action: 'save_profile',
            name: document.getElementById('editName').value.trim(),
            email: document.getElementById('editEmail').value.trim(),
            department: document.getElementById('editDepartment').value.trim()
        });
        window.location.reload();
    } catch (error) {
        alert(error.message);
    } finally {
        saveButton.disabled = false;
    }
});

document.getElementById('changePasswordBtn').addEventListener('click', function () {
    document.getElementById('passwordError').hidden = true;
    passwordForm.reset();
    openModal(passwordModal, this);
});
document.getElementById('closePasswordModal').addEventListener('click', () => closeModal(passwordModal));
passwordModal.addEventListener('click', event => {
    if (event.target === passwordModal) closeModal(passwordModal);
});
passwordForm.addEventListener('submit', async event => {
    event.preventDefault();
    const errorElement = document.getElementById('passwordError');
    errorElement.hidden = true;
    const submitButton = passwordForm.querySelector('[type="submit"]');
    submitButton.disabled = true;
    try {
        await postProfileAction({
            action: 'change_password',
            current_password: document.getElementById('currentPassword').value,
            new_password: document.getElementById('newPassword').value,
            confirm_password: document.getElementById('confirmPassword').value
        });
        passwordForm.reset();
        closeModal(passwordModal);
        alert('Password changed.');
    } catch (error) {
        errorElement.textContent = error.message;
        errorElement.hidden = false;
    } finally {
        submitButton.disabled = false;
    }
});

document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    if (!editProfileModal.hidden) closeModal(editProfileModal);
    if (!passwordModal.hidden) closeModal(passwordModal);
});
