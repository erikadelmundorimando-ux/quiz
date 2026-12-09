<?php
require_once __DIR__ . '/includes/config.php';
if (is_logged_in()) {
    if (!in_array($_SESSION['role'] ?? '', ['admin', 'teacher', 'student'], true)) {
        session_destroy();
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
    header('Location: ' . BASE_URL . '/' . $_SESSION['role'] . '/dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Login — E-Learning System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, #1a2233 0%, #2563eb 100%);
            min-height: 100vh;
            display: flex; align-items: center; justify-content: center;
            padding: 20px;
        }
        .auth-card {
            background: #fff; border-radius: 20px; padding: 48px 40px;
            width: 100%; max-width: 420px;
            box-shadow: 0 20px 60px rgba(0,0,0,.3);
        }
        .auth-logo { text-align: center; margin-bottom: 32px; }
        .logo-icon {
            width: 64px; height: 64px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            border-radius: 16px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 28px; color: #fff; margin-bottom: 14px;
        }
        .auth-logo h1 { font-size: 22px; font-weight: 800; color: #1e293b; }
        .auth-logo p  { font-size: 14px; color: #64748b; margin-top: 4px; }
        .form-label { font-weight: 600; font-size: 13px; color: #1e293b; display: block; margin-bottom: 6px; }
        .input-wrap { position: relative; margin-bottom: 18px; }
        .input-wrap .bi {
            position: absolute; left: 12px; top: 50%;
            transform: translateY(-50%); color: #94a3b8; font-size: 16px;
        }
        .input-wrap input {
            width: 100%; padding: 11px 14px 11px 38px;
            border: 1.5px solid #e2e8f0; border-radius: 10px;
            font-size: 14px; font-family: inherit;
            transition: border-color .2s, box-shadow .2s; outline: none;
        }
        .input-wrap input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,.12);
        }
        .role-label { font-weight: 600; font-size: 13px; color: #1e293b; margin-bottom: 8px; display: block; }
        .role-row { display: flex; gap: 12px; margin-bottom: 24px; }
        .role-opt {
            flex: 1; border: 2px solid #e2e8f0; border-radius: 10px;
            padding: 10px 14px; cursor: pointer;
            display: flex; align-items: center; gap: 8px;
            font-size: 14px; font-weight: 600; color: #64748b;
            transition: all .2s; user-select: none;
        }
        .role-opt input { display: none; }
        .role-opt.active { border-color: #2563eb; background: #eff6ff; color: #2563eb; }
        .role-dot {
            width: 16px; height: 16px; border: 2px solid currentColor;
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .role-dot::after {
            content: ''; width: 8px; height: 8px; border-radius: 50%;
            background: #2563eb; display: none;
        }
        .role-opt.active .role-dot::after { display: block; }
        .btn-login {
            width: 100%; padding: 12px; background: #2563eb; color: #fff;
            border: none; border-radius: 10px; font-size: 15px; font-weight: 700;
            cursor: pointer; font-family: inherit; transition: background .2s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-login:hover  { background: #1d4ed8; }
        .btn-login:disabled { opacity: .7; cursor: not-allowed; }
        .alert-err {
            background: #fef2f2; border: 1px solid #fecaca; color: #dc2626;
            border-radius: 10px; padding: 10px 14px; font-size: 13px; font-weight: 500;
            display: none; align-items: center; gap: 8px; margin-bottom: 16px;
        }
        .demo-note { text-align: center; margin-top: 20px; font-size: 12px; color: #94a3b8; }
        .demo-note b { color: #64748b; }
        .auth-footer { text-align: center; margin-top: 24px; font-size: 14px; color: #64748b; border-top: 1px solid #f1f5f9; padding-top: 20px; }
        .auth-footer a { color: #2563eb; text-decoration: none; font-weight: 700; margin-left: 4px; }
        .auth-footer a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<div class="auth-card">
    <div class="auth-logo">
        <div class="logo-icon"><i class="bi bi-mortarboard-fill"></i></div>
        <h1>E-Learning System</h1>
        <p>Please sign in to your account</p>
    </div>

    <div class="alert-err" id="loginErr">
        <i class="bi bi-exclamation-circle-fill"></i>
        <span id="loginErrMsg">Invalid username or password!</span>
    </div>

    <!-- onsubmit="return false" prevents any native GET/POST submission -->
    <form id="loginForm" onsubmit="return false;">
        <label class="form-label">Username</label>
        <div class="input-wrap">
            <i class="bi bi-person"></i>
            <input type="text" id="f_username" name="username" placeholder="username" autocomplete="username" required>
        </div>

        <label class="form-label">Password</label>
        <div class="input-wrap">
            <i class="bi bi-lock"></i>
            <input type="password" id="f_password" name="password" placeholder="password" autocomplete="current-password" required>
        </div>

        <button type="button" class="btn-login" id="loginBtn" onclick="doLogin()">
            <i class="bi bi-box-arrow-in-right"></i> Sign In
        </button>


    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const BASE = '<?= BASE_URL ?>';

    function parseJsonResponse(r) {
        return r.text().then(t => {
            try { return JSON.parse(t); }
            catch (e) { throw new Error('Invalid server response.'); }
        });
    }

    // Enter key support
    document.getElementById('loginForm').addEventListener('keydown', e => {
        if (e.key === 'Enter') doLogin();
    });

    function doLogin() {
        const btn      = document.getElementById('loginBtn');
        if (btn.disabled) return;
        const username = document.getElementById('f_username').value.trim();
        const password = document.getElementById('f_password').value;
        const errDiv   = document.getElementById('loginErr');
        const errMsg   = document.getElementById('loginErrMsg');

        errDiv.style.display = 'none';

        if (!username || !password) {
            errDiv.style.display = 'flex';
            errMsg.textContent = 'Please enter your username and password.';
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Signing in...';

        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const fd = new FormData();
        fd.append('username', username);
        fd.append('password', password);
        if (csrf) fd.append('csrf_token', csrf);

        fetch(BASE + '/ajax/auth.php', {
            method: 'POST',
            headers: csrf ? { 'X-CSRF-Token': csrf } : {},
            body: fd
        })
        .then(parseJsonResponse)
        .then(data => {
            if (data.success) {
                btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Redirecting...';
                window.location.href = data.redirect;
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Login Failed',
                    text: data.message || 'Invalid username or password.',
                    confirmButtonColor: '#2563eb'
                });
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-box-arrow-in-right"></i> Sign In';
            }
        })
        .catch(err => {
            Swal.fire({
                icon: 'error',
                title: 'Connection Error',
                text: 'Could not connect to the server. Please check your connection.',
                confirmButtonColor: '#2563eb'
            });
            btn.disabled = false;
            btn.innerHTML = 'Login';
        });
    }
</script>
</body>
</html>