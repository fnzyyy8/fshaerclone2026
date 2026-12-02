<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Login - JARS System</title>
    <link rel="icon" href="{{ asset('assets/JARS_ICON.png') }}" type="image/png">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            min-height: 100%;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #072a40;
            min-height: 100vh;
            min-height: 100dvh;
            overflow-x: hidden;
            overflow-y: auto;
            position: relative;
        }

        /* FULLSCREEN VIDEO BACKGROUND */
        .video-bg-wrapper {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            overflow: hidden;
            background: linear-gradient(135deg, #072a40 0%, #046894 55%, #0d5c46 100%);
        }

        .video-bg {
            position: absolute;
            top: 50%;
            left: 50%;
            min-width: 100%;
            min-height: 100%;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transform: translate(-50%, -50%);
            pointer-events: none;
        }

        .video-overlay {
            position: fixed;
            inset: 0;
            z-index: 1;
            background: linear-gradient(
                135deg,
                rgba(7, 42, 64, 0.62) 0%,
                rgba(4, 155, 213, 0.25) 50%,
                rgba(13, 92, 70, 0.58) 100%
            );
            pointer-events: none;
        }

        /* CENTERED LOGIN WRAPPER */
        .login-wrapper {
            position: relative;
            z-index: 2;
            width: 100%;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 28px 16px;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.45);
            border-radius: 24px;
            padding: 40px 36px;
            box-shadow: 0 24px 60px rgba(7, 42, 64, 0.35);
            animation: cardFadeIn 0.45s ease-out;
        }

        @keyframes cardFadeIn {
            from {
                opacity: 0;
                transform: translateY(14px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-header {
            text-align: center;
            margin-bottom: 28px;
        }

        .header-logos {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
        }

        .header-logo {
            width: 112px;
            height: auto;
            transition: transform 0.3s ease, filter 0.3s ease;
            filter: drop-shadow(0 4px 10px rgba(4, 155, 213, 0.18));
        }

        .header-logo:hover {
            transform: translateY(-2px) scale(1.03);
            filter: drop-shadow(0 6px 14px rgba(4, 155, 213, 0.28));
        }

        .login-title {
            font-size: 26px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 6px;
            letter-spacing: -0.01em;
        }

        .login-subtitle {
            color: #475569;
            font-size: 14px;
            font-weight: 400;
        }

        .login-form {
            position: relative;
        }

        .form-group {
            position: relative;
            margin-bottom: 18px;
        }

        .form-input {
            width: 100%;
            padding: 15px 46px 15px 48px;
            border: 2px solid #e2e8f0;
            border-radius: 14px;
            font-size: 15px;
            background: rgba(255, 255, 255, 0.95);
            color: #1e293b;
            font-weight: 500;
            transition: all 0.25s ease;
        }

        .form-input:focus {
            outline: none;
            border-color: #049BD5;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(4, 155, 213, 0.14);
        }

        .form-input::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }

        .input-icon {
            position: absolute;
            left: 17px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 15px;
            transition: color 0.25s ease;
            pointer-events: none;
        }

        .form-input:focus + .input-icon {
            color: #049BD5;
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            font-size: 15px;
            transition: color 0.25s ease;
            padding: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .password-toggle:hover {
            color: #049BD5;
        }

        .remember-forgot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin: 6px 0 24px;
            font-size: 14px;
            flex-wrap: wrap;
        }

        .remember-me {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #475569;
            cursor: pointer;
            user-select: none;
        }

        .remember-me input[type="checkbox"] {
            width: 16px;
            height: 16px;
            accent-color: #049BD5;
            cursor: pointer;
        }

        .forgot-password {
            color: #049BD5;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.25s ease;
        }

        .forgot-password:hover {
            color: #1BB379;
        }

        .login-btn {
            width: 100%;
            padding: 15px 16px;
            background: linear-gradient(135deg, #049BD5 0%, #0385b8 48%, #1BB379 100%);
            color: #ffffff;
            border: none;
            border-radius: 14px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 22px rgba(4, 155, 213, 0.32);
        }

        .login-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.22), transparent);
            transition: left 0.6s;
        }

        .login-btn:hover::before {
            left: 100%;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 28px rgba(4, 155, 213, 0.42);
        }

        .login-btn:active {
            transform: translateY(0);
        }

        .login-btn.loading {
            pointer-events: none;
            opacity: 0.85;
        }

        .login-btn .spinner {
            display: none;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.35);
            border-top: 2px solid #ffffff;
            border-radius: 50%;
            animation: spin 0.9s linear infinite;
            margin: 0 auto;
        }

        .login-btn.loading .spinner {
            display: block;
        }

        .login-btn.loading .btn-text {
            display: none;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .error-message {
            background: #fef2f2;
            color: #dc2626;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13.5px;
            margin-bottom: 18px;
            border: 1px solid #fecaca;
            border-left: 4px solid #dc2626;
        }

        .footer {
            text-align: center;
            margin-top: 24px;
            font-size: 12px;
            color: #64748b;
        }

        /* RESPONSIVE ADJUSTMENTS */
        @media (max-width: 480px) {
            .login-wrapper {
                padding: 20px 14px;
            }

            .login-container {
                padding: 28px 22px;
                border-radius: 20px;
            }

            .header-logo {
                width: 92px;
            }

            .login-header {
                margin-bottom: 22px;
            }

            .login-title {
                font-size: 22px;
            }

            .login-subtitle {
                font-size: 13px;
            }

            .form-input {
                padding: 13px 42px 13px 44px;
                font-size: 15px;
                border-radius: 12px;
            }

            .input-icon {
                left: 15px;
                font-size: 14px;
            }

            .remember-forgot {
                font-size: 13px;
                margin-bottom: 20px;
            }

            .login-btn {
                padding: 14px;
                font-size: 15px;
                border-radius: 12px;
            }

            .footer {
                margin-top: 20px;
            }
        }

        @media (max-height: 640px) {
            .login-wrapper {
                align-items: flex-start;
                padding-top: 20px;
                padding-bottom: 20px;
            }

            .login-container {
                padding: 24px 28px;
            }

            .header-logo {
                width: 80px;
            }

            .login-header {
                margin-bottom: 18px;
            }

            .form-group {
                margin-bottom: 14px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .login-container {
                animation: none;
            }

            .login-btn,
            .header-logo,
            .form-input {
                transition: none;
            }
        }
    </style>
</head>
<body>
    <!-- Fullscreen Video Background -->
    <div class="video-bg-wrapper" aria-hidden="true">
        <video class="video-bg" autoplay muted loop playsinline preload="auto">
            <source src="{{ asset('assets/JARGAS_LOGIN_VIDEO.mp4') }}" type="video/mp4">
        </video>
    </div>
    <div class="video-overlay" aria-hidden="true"></div>

    <!-- Centered Login Card -->
    <main class="login-wrapper">
        <div class="login-container">
            <div class="login-header">
                <div class="header-logos">
                    <img src="{{ asset('assets/JARS_ICON_LOGIN_FORM.png') }}" alt="JARS Logo" class="header-logo">
                </div>
                <h1 class="login-title">Welcome Back</h1>
                <p class="login-subtitle">Sign in to your account</p>
            </div>

            <form class="login-form" id="loginForm" method="POST" action="{{ route('login.post') }}">
                @csrf
                <div id="errorMessage" class="error-message" style="display: none;"></div>

                @if ($errors->any())
                    <div class="error-message">
                        @foreach ($errors->all() as $error)
                            {{ $error }}
                        @endforeach
                    </div>
                @endif

                <div class="form-group">
                    <input type="text" id="username" name="username" class="form-input" placeholder="Username" value="{{ old('username') }}" autocomplete="username" required>
                    <i class="fas fa-user input-icon"></i>
                </div>

                <div class="form-group">
                    <input type="password" id="password" name="password" class="form-input" placeholder="Password" autocomplete="current-password" required>
                    <i class="fas fa-lock input-icon"></i>
                    <button type="button" class="password-toggle" id="togglePassword" aria-label="Toggle password visibility">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>

                <div class="remember-forgot">
                    <label class="remember-me">
                        <input type="checkbox" id="remember" name="remember" {{ old('remember') ? 'checked' : '' }}>
                        <span>Remember me</span>
                    </label>
                    <a href="#" class="forgot-password">Forgot Password?</a>
                </div>

                <button type="submit" class="login-btn" id="loginBtn">
                    <span class="btn-text">Sign In</span>
                    <div class="spinner"></div>
                </button>
            </form>

            <div class="footer">
                <p>&copy; 2026 FSHMIRAVM</p>
            </div>
        </div>
    </main>

    <script>
        let csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        async function refreshCsrfToken() {
            const res = await fetch('{{ route("csrf.token", [], false) }}', {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) {
                throw new Error('Failed to refresh CSRF token');
            }
            const data = await res.json();
            if (data && data.token) {
                csrfToken = data.token;
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', csrfToken);
                const tokenInput = document.querySelector('#loginForm input[name="_token"]');
                if (tokenInput) tokenInput.value = csrfToken;
            }
            return csrfToken;
        }

        const togglePassword = document.getElementById('togglePassword');
        const passwordField = document.getElementById('password');
        const toggleIcon = togglePassword.querySelector('i');

        togglePassword.addEventListener('click', function() {
            const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordField.setAttribute('type', type);

            if (type === 'password') {
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            } else {
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            }
        });

        const loginForm = document.getElementById('loginForm');
        const loginBtn = document.getElementById('loginBtn');
        const errorMessage = document.getElementById('errorMessage');

        loginForm.addEventListener('submit', async function(e) {
            e.preventDefault();

            loginBtn.classList.add('loading');
            hideError();

            const formData = new FormData(loginForm);
            const loginData = {
                username: formData.get('username'),
                password: formData.get('password'),
                remember: formData.get('remember') ? true : false
            };

            const sendLoginRequest = () => fetch('{{ route("login.post", [], false) }}', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(loginData)
            });

            try {
                let response = await sendLoginRequest();

                if (response.status === 419) {
                    await refreshCsrfToken();
                    response = await sendLoginRequest();
                }

                if (response.status === 419) {
                    showError('Sesi halaman kedaluwarsa. Memuat ulang halaman...');
                    setTimeout(() => window.location.reload(), 1000);
                    return;
                }

                const result = await response.json();

                if (result.success) {
                    showSuccess('Login successful! Redirecting...');

                    setTimeout(() => {
                        window.location.href = result.redirect || '/dashboard';
                    }, 1500);
                } else {
                    showError(result.message || 'Login failed. Please try again.');
                }
            } catch (error) {
                console.error('Login error:', error);
                showError('Network error. Please check your connection and try again.');
            } finally {
                loginBtn.classList.remove('loading');
            }
        });

        function showError(message) {
            errorMessage.style.background = '#fef2f2';
            errorMessage.style.color = '#dc2626';
            errorMessage.style.borderColor = '#fecaca';
            errorMessage.style.borderLeftColor = '#dc2626';
            errorMessage.textContent = message;
            errorMessage.style.display = 'block';
            errorMessage.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        function hideError() {
            errorMessage.style.display = 'none';
        }

        function showSuccess(message) {
            errorMessage.style.background = '#ecfdf5';
            errorMessage.style.color = '#065f46';
            errorMessage.style.borderColor = '#a7f3d0';
            errorMessage.style.borderLeftColor = '#1BB379';
            errorMessage.textContent = message;
            errorMessage.style.display = 'block';
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('username').focus();
        });

        const inputs = document.querySelectorAll('.form-input');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentNode.classList.add('focused');
            });

            input.addEventListener('blur', function() {
                if (!this.value) {
                    this.parentNode.classList.remove('focused');
                }
            });
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && e.ctrlKey) {
                loginForm.dispatchEvent(new Event('submit'));
            }
        });

        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                refreshCsrfToken().catch(() => {});
            }
        });

        window.addEventListener('load', function() {
            fetch('{{ route("auth.check", [], false) }}', {
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(response => response.json())
            .then(result => {
                if (result.success && result.authenticated && result.user) {
                    const roles = result.user.roles || [];
                    let redirectUrl = '/dashboard';

                    if (roles.includes('super_admin') || roles.includes('admin')) {
                        redirectUrl = '/dashboard';
                    } else if (roles.includes('jalur')) {
                        redirectUrl = '/jalur';
                    } else if (roles.includes('sk')) {
                        redirectUrl = '/sk/create';
                    } else if (roles.includes('sr')) {
                        redirectUrl = '/sr/create';
                    } else if (roles.includes('gas_in')) {
                        redirectUrl = '/gas-in/create';
                    } else if (roles.includes('cgp')) {
                        redirectUrl = '/approvals/cgp';
                    } else if (roles.includes('tracer')) {
                        redirectUrl = '/dashboard';
                    }
                    window.location.href = redirectUrl;
                }
            })
            .catch(() => {

            });
        });
    </script>
</body>
</html>
