(() => {
    const password = document.getElementById('pswd');
    const toggle = document.getElementById('show-password');
    const capsLock = document.getElementById('caps-lock');

    function reveal(visible) {
        password.type = visible ? 'text' : 'password';
        const label = visible ? 'Passwort ausblenden' : 'Passwort anzeigen';
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
    }

    toggle.hidden = false;
    toggle.addEventListener('click', () => reveal(password.type === 'password'));
    password.form.addEventListener('submit', () => reveal(false));
    window.addEventListener('pagehide', () => reveal(false));

    function updateCapsLock(event) {
        capsLock.hidden = !event.getModifierState('CapsLock');
    }
    password.addEventListener('keydown', updateCapsLock);
    password.addEventListener('keyup', updateCapsLock);
    password.addEventListener('blur', () => { capsLock.hidden = true; });
})();
