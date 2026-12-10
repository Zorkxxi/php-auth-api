'use strict';

let securityToken = null;

document.addEventListener('DOMContentLoaded', () => {
    const page = document.body.dataset.page;

    if (page === 'register') {
        initRegisterPage();
    }

    if (page === 'login') {
        initLoginPage();
    }

    if (page === 'profile') {
        initProfilePage();
    }
});

function byId(id) {
    return document.getElementById(id);
}

async function refreshSecurityToken() {
    const response = await fetch('/api/form-token', {
        method: 'GET',
        credentials: 'same-origin'
    });

    if (!response.ok) {
        throw new Error('Не удалось подготовить форму.');
    }

    securityToken = await response.json();
    return securityToken;
}

async function ensureSecurityToken() {
    if (securityToken === null) {
        await refreshSecurityToken();
    }

    return securityToken;
}

async function submitJson(path, method, payload) {
    const token = await ensureSecurityToken();
    const response = await fetch(path, {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': token.csrf_token
        },
        body: JSON.stringify({
            ...payload,
            form_token: token.form_token
        })
    });

    let data = null;

    try {
        data = await response.json();
    } catch (error) {
        data = null;
    }

    try {
        await refreshSecurityToken();
    } catch (error) {
        securityToken = null;
    }

    return {
        ok: response.ok,
        status: response.status,
        data
    };
}

function enableAfterMinimumInterval(button) {
    if (!button) {
        return;
    }

    button.disabled = true;
    const seconds = securityToken && securityToken.min_fill_seconds ? securityToken.min_fill_seconds : 2;

    window.setTimeout(() => {
        button.disabled = false;
    }, seconds * 1000 + 150);
}

async function prepareButton(button, statusElement) {
    try {
        await refreshSecurityToken();
        enableAfterMinimumInterval(button);
    } catch (error) {
        setStatus(statusElement, 'Не удалось подготовить форму. Обновите страницу.');
    }
}

function clearMessages(statusElement, errorsElement) {
    if (statusElement) {
        statusElement.textContent = '';
    }

    if (errorsElement) {
        errorsElement.textContent = '';
    }
}

function setStatus(statusElement, message) {
    if (statusElement) {
        statusElement.textContent = message;
    }
}

function showApiError(result, statusElement, errorsElement) {
    clearMessages(statusElement, errorsElement);

    const error = result.data && result.data.error ? result.data.error : null;
    setStatus(statusElement, error && error.message ? error.message : 'Запрос не выполнен.');

    if (error && error.fields && errorsElement) {
        Object.keys(error.fields).forEach((field) => {
            const item = document.createElement('li');
            item.textContent = error.fields[field];
            errorsElement.appendChild(item);
        });
    }
}

function initRegisterPage() {
    const form = byId('register-form');
    const button = byId('register-submit');
    const statusElement = byId('form-status');
    const errorsElement = byId('form-errors');

    prepareButton(button, statusElement);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearMessages(statusElement, errorsElement);
        button.disabled = true;

        try {
            const result = await submitJson('/api/register', 'POST', {
                name: byId('register-name').value,
                email: byId('register-email').value,
                password: byId('register-password').value,
                password_confirmation: byId('register-password-confirmation').value,
                website: byId('register-website').value
            });

            if (result.ok) {
                form.reset();
                setStatus(statusElement, 'Регистрация завершена. Переходим ко входу…');
                window.setTimeout(() => {
                    window.location.href = '/login';
                }, 900);
            } else {
                showApiError(result, statusElement, errorsElement);
            }
        } catch (error) {
            setStatus(statusElement, 'Ошибка сети. Попробуйте ещё раз.');
        } finally {
            enableAfterMinimumInterval(button);
        }
    });
}

function initLoginPage() {
    const form = byId('login-form');
    const button = byId('login-submit');
    const statusElement = byId('form-status');
    const errorsElement = byId('form-errors');

    prepareButton(button, statusElement);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearMessages(statusElement, errorsElement);
        button.disabled = true;

        try {
            const result = await submitJson('/api/login', 'POST', {
                email: byId('login-email').value,
                password: byId('login-password').value,
                website: byId('login-website').value
            });

            if (result.ok) {
                setStatus(statusElement, 'Вход выполнен.');
                window.location.href = '/profile';
            } else {
                showApiError(result, statusElement, errorsElement);
            }
        } catch (error) {
            setStatus(statusElement, 'Ошибка сети. Попробуйте ещё раз.');
        } finally {
            enableAfterMinimumInterval(button);
        }
    });
}

async function initProfilePage() {
    const logoutButton = byId('logout-button');
    const profileForm = byId('profile-form');
    const passwordForm = byId('password-form');
    const profileButton = byId('profile-submit');
    const passwordButton = byId('password-submit');
    const statusElement = byId('form-status');
    const errorsElement = byId('form-errors');

    try {
        const response = await fetch('/api/me', { credentials: 'same-origin' });

        if (response.status === 401) {
            window.location.replace('/login');
            return;
        }

        if (!response.ok) {
            throw new Error('profile load failed');
        }

        const data = await response.json();
        fillProfile(data.user);
        await refreshSecurityToken();
        enableAfterMinimumInterval(logoutButton);
        enableAfterMinimumInterval(profileButton);
        enableAfterMinimumInterval(passwordButton);
    } catch (error) {
        setStatus(statusElement, 'Не удалось загрузить профиль.');
        return;
    }

    logoutButton.addEventListener('click', async () => {
        clearMessages(statusElement, errorsElement);
        logoutButton.disabled = true;

        try {
            const token = await ensureSecurityToken();
            const response = await fetch('/api/logout', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-Token': token.csrf_token
                }
            });

            if (response.ok) {
                window.location.href = '/login';
                return;
            }

            setStatus(statusElement, 'Не удалось выйти.');
        } catch (error) {
            setStatus(statusElement, 'Ошибка сети. Попробуйте ещё раз.');
        } finally {
            enableAfterMinimumInterval(logoutButton);
        }
    });

    profileForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearMessages(statusElement, errorsElement);
        profileButton.disabled = true;

        try {
            const result = await submitJson('/api/me', 'PATCH', {
                name: byId('profile-name').value,
                email: byId('profile-email').value,
                website: byId('profile-website').value
            });

            if (result.ok) {
                fillProfile(result.data.user);
                setStatus(statusElement, 'Профиль обновлён.');
            } else {
                showApiError(result, statusElement, errorsElement);
            }
        } catch (error) {
            setStatus(statusElement, 'Ошибка сети. Попробуйте ещё раз.');
        } finally {
            enableAfterMinimumInterval(profileButton);
        }
    });

    passwordForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearMessages(statusElement, errorsElement);
        passwordButton.disabled = true;

        try {
            const result = await submitJson('/api/me/password', 'POST', {
                current_password: byId('current-password').value,
                password: byId('new-password').value,
                password_confirmation: byId('new-password-confirmation').value,
                website: byId('password-website').value
            });

            if (result.ok) {
                passwordForm.reset();
                setStatus(statusElement, 'Пароль изменён. Другие сессии завершены.');
            } else {
                showApiError(result, statusElement, errorsElement);
            }
        } catch (error) {
            setStatus(statusElement, 'Ошибка сети. Попробуйте ещё раз.');
        } finally {
            enableAfterMinimumInterval(passwordButton);
        }
    });
}

function fillProfile(user) {
    byId('profile-name-view').textContent = user.name;
    byId('profile-email-view').textContent = user.email;
    byId('profile-name').value = user.name;
    byId('profile-email').value = user.email;
}
