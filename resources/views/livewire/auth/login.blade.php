<div class="pintrax-login-form">

    @if (session('status'))
        <x-mary-alert icon="o-check-circle" class="alert-success mb-4">
            {{ session('status') }}
        </x-mary-alert>
    @endif

    <form wire:submit="login">

        <div class="pintrax-field">
            <label for="email">
                {{ ucfirst(__('laravel-crm::lang.email_address')) }}
            </label>

            <div class="pintrax-input-wrap">
                <span class="pintrax-input-icon">✉</span>
                <input
                    id="email"
                    type="email"
                    wire:model="email"
                    placeholder="Enter your email address"
                    autocomplete="email"
                    required
                    autofocus
                >
            </div>
            @error('email')
                <span class="pintrax-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="pintrax-field">
            <label for="password">
                {{ ucfirst(__('laravel-crm::lang.password')) }}
            </label>

            <div class="pintrax-input-wrap">
                <span class="pintrax-input-icon">🔒</span>
                <input
                    id="password"
                    type="password"
                    wire:model="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="pintrax-password-toggle"
                    onclick="togglePintraxPassword()"
                    aria-label="Show password"
                >
                    <svg id="pintrax-eye" xmlns="http://www.w3.org/2000/svg"
                         width="20" height="20" viewBox="0 0 24 24"
                         fill="none" stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </button>
            </div>
            @error('password')
                <span class="pintrax-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="pintrax-login-options">
            <label class="pintrax-remember">
                <input
                    type="checkbox"
                    wire:model="remember"
                >
                <span>{{ ucfirst(__('laravel-crm::lang.remember_me')) }}</span>
            </label>

            <a href="{{ route('laravel-crm.password.request') }}">
                {{ ucfirst(__('laravel-crm::lang.forgot_password')) }}?
            </a>
        </div>

        <button type="submit" class="pintrax-submit" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="login">
                {{ ucfirst(__('laravel-crm::lang.login')) }}
                <span class="pintrax-submit-arrow">→</span>
            </span>
            <span wire:loading wire:target="login">
                Signing in...
            </span>
        </button>

    </form>
</div>

<style>
    .pintrax-login-form {
        width: 100%;
    }

    .pintrax-login-form .pintrax-field {
        margin-bottom: 22px;
    }

    .pintrax-login-form .pintrax-field label {
        display: block;
        margin-bottom: 9px;
        color: #34443f;
        font-size: 13px;
        font-weight: 600;
    }

    .pintrax-login-form .pintrax-input-wrap {
        position: relative;
        display: flex;
        align-items: center;
        min-height: 52px;
        border: 1px solid #dce5e1;
        border-radius: 10px;
        background: #fff;
        transition: border-color .2s, box-shadow .2s;
    }

    .pintrax-login-form .pintrax-input-wrap:focus-within {
        border-color: #0f766e;
        box-shadow: 0 0 0 3px rgba(15, 118, 110, .10);
    }

    .pintrax-login-form .pintrax-input-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 46px;
        flex-shrink: 0;
        color: #8b9b95;
        font-size: 17px;
    }

    .pintrax-login-form .pintrax-input-wrap input {
        width: 100%;
        min-width: 0;
        height: 50px;
        padding: 0 12px 0 0;
        border: 0;
        outline: 0;
        background: transparent;
        color: #263b35;
        font-family: inherit;
        font-size: 14px;
        box-shadow: none;
    }

    .pintrax-login-form .pintrax-input-wrap input::placeholder {
        color: #a8b3ae;
    }

    .pintrax-login-form .pintrax-password-toggle {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 48px;
        flex-shrink: 0;
        border: 0;
        background: transparent;
        color: #84938d;
        cursor: pointer;
    }

    .pintrax-login-form .pintrax-password-toggle:hover {
        color: #0f766e;
    }

    .pintrax-login-form .pintrax-login-options {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin: 4px 0 28px;
        font-size: 13px;
    }

    .pintrax-login-form .pintrax-remember {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #64736d;
        cursor: pointer;
    }

    .pintrax-login-form .pintrax-remember input {
        width: 16px;
        height: 16px;
        accent-color: #0f766e;
        cursor: pointer;
    }

    .pintrax-login-form .pintrax-login-options a {
        color: #0f766e;
        font-weight: 600;
        text-decoration: none;
    }

    .pintrax-login-form .pintrax-login-options a:hover {
        text-decoration: underline;
    }

    .pintrax-login-form .pintrax-submit {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        min-height: 52px;
        padding: 0 20px;
        border: 0;
        border-radius: 10px;
        background: linear-gradient(135deg, #0f766e, #115e59);
        color: #fff;
        font-family: inherit;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 5px 14px rgba(15, 118, 110, .18);
        transition: transform .2s, box-shadow .2s;
    }

    .pintrax-login-form .pintrax-submit:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(15, 118, 110, .25);
    }

    .pintrax-login-form .pintrax-submit:disabled {
        opacity: .65;
        cursor: not-allowed;
        transform: none;
    }

    .pintrax-login-form .pintrax-submit-arrow {
        margin-left: 8px;
        font-size: 18px;
    }

    .pintrax-login-form .pintrax-error {
        display: block;
        margin-top: 6px;
        color: #dc2626;
        font-size: 12px;
    }

    @media (max-width: 480px) {
        .pintrax-login-form .pintrax-login-options {
            font-size: 12px;
        }
    }
</style>

<script>
    function togglePintraxPassword() {
        const password = document.getElementById('password');
        const eye = document.getElementById('pintrax-eye');

        if (!password || !eye) return;

        const isPassword = password.type === 'password';
        password.type = isPassword ? 'text' : 'password';

        eye.innerHTML = isPassword
            ? '<path d="M3 3l18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3.1 3.8"/><path d="M6.6 6.6C3.7 8.5 2 12 2 12s3.6 7 10 7a10 10 0 0 0 4-.8"/>'
            : '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>';
    }
</script>