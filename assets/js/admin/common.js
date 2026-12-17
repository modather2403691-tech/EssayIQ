(function () {
    const script = document.currentScript;
    const logoutUrl = script?.dataset.logoutUrl || '/EssayIQ/auth/logout.php';

    function initials(name) {
        return name.trim().split(/\s+/).slice(0, 2)
            .map(part => part[0]?.toUpperCase() || '').join('') || 'A';
    }

    window.iegRefreshAdminNavbar = function (photoOverride, nameOverride) {
        const nameElement = document.getElementById('navAdminName');
        const image = document.getElementById('navAdminPhoto');
        const text = document.getElementById('navAdminInitials');
        const currentName = nameOverride || script?.dataset.adminName || nameElement?.textContent || 'Administrator';
        const photoUrl = typeof photoOverride === 'string'
            ? photoOverride
            : (script?.dataset.adminPhoto || '');

        if (script && typeof photoOverride === 'string') script.dataset.adminPhoto = photoUrl;
        if (script && nameOverride) script.dataset.adminName = currentName;
        if (nameElement) nameElement.textContent = currentName;
        if (!image || !text) return;

        const showInitial = () => {
            image.onload = null;
            image.onerror = null;
            image.removeAttribute('src');
            image.classList.remove('is-visible');
            image.hidden = true;
            text.hidden = false;
            text.textContent = initials(currentName);
        };

        if (!photoUrl) {
            showInitial();
            return;
        }

        image.onload = () => {
            image.classList.add('is-visible');
            image.hidden = false;
            text.hidden = true;
        };
        image.onerror = showInitial;
        image.hidden = false;
        image.src = photoUrl;
        if (image.complete && image.naturalWidth > 0) image.onload();
    };

    window.iegRefreshAdminNavbar();
    document.getElementById('adminLogoutBtn')?.addEventListener('click', function () {
        if (confirm('Leave the Admin Dashboard?')) {
            window.location.href = logoutUrl;
        }
    });
})();
