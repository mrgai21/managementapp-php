/* Login screen: posts to backend/api/auth.php and follows the API's answer. */
(function () {
    const form = document.getElementById('login-form');
    const errorBox = document.getElementById('login-error');
    const button = document.getElementById('btn-login');

    function showError(message) {
        errorBox.textContent = message;
        errorBox.classList.add('show');
    }

    // already signed in? go straight in
    AR.whoami()
        .then((session) => { window.location = session.home; })
        .catch(() => { /* not signed in: stay here */ });

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        errorBox.classList.remove('show');
        button.disabled = true;
        button.textContent = 'Signing in...';

        try {
            const result = await AR.api('api/auth.php?action=login', {
                method: 'POST',
                body: {
                    email: document.getElementById('email').value.trim(),
                    password: document.getElementById('password').value,
                },
            });
            window.location = result.home || 'index.html';
        } catch (e) {
            if (e.status === 500 || e.status === 0 || e.status === undefined) {
                showError(e.message);
                document.getElementById('login-setup').textContent =
                    'If this mentions the database, import database/schema.sql then database/seed.sql in phpMyAdmin and check backend/app/config.php.';
            } else {
                showError(e.message);
            }
            button.disabled = false;
            button.textContent = 'Sign in';
        }
    });
})();
