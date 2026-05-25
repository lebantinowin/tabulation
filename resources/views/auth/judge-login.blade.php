@extends('layouts.app')

@section('title', 'Judge Login')

@section('content')
<style>
    .login-page {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #F5F5F0;
    }
    
    .login-card {
        background: #fff;
        border-radius: 16px;
        padding: 2.5rem;
        width: 100%;
        max-width: 420px;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
        border: 1px solid #ddd;
    }
    
    .login-header {
        text-align: center;
        margin-bottom: 2rem;
    }
    
    .login-header h2 {
        color: #040D12;
        font-size: 1.75rem;
        margin-bottom: 0.5rem;
    }
    
    .login-header p {
        color: #666;
        font-size: 0.9rem;
    }
    
    .login-card .btn {
        width: 100%;
        padding: 0.85rem;
        font-size: 1rem;
        margin-top: 0.5rem;
    }
    
    .login-footer {
        text-align: center;
        margin-top: 1.5rem;
        padding-top: 1.5rem;
        border-top: 1px solid #eee;
    }
    
    .login-footer a {
        color: #666;
        text-decoration: none;
        font-weight: 500;
    }
    
    .login-footer a:hover {
        color: #040D12;
        text-decoration: underline;
    }
    
    .code-input {
        text-transform: uppercase;
        letter-spacing: 8px;
        text-align: center;
        font-size: 1.5rem !important;
        font-weight: bold;
        padding-right: 2.5rem; /* Space for eye icon */
    }

    .input-wrapper {
        position: relative;
        display: flex;
        align-items: center;
    }

    .eye-icon {
        position: absolute;
        right: 15px;
        color: #888;
        cursor: pointer;
        font-size: 1.2rem;
        user-select: none;
    }
    
    .eye-icon:hover {
        color: #333;
    }

    /* Hide native browser password reveal buttons (Edge, IE, Chrome) */
    input[type="password"]::-ms-reveal,
    input[type="password"]::-ms-clear,
    input[type="password"]::-webkit-credentials-auto-fill-button,
    input[type="password"]::-webkit-contacts-auto-fill-button {
        display: none !important;
        visibility: hidden;
        pointer-events: none;
    }
</style>

<div class="login-page">
    <div class="login-card">
        <div style="text-align: center; margin-bottom: 1.5rem;">
            <img src="{{ asset('ts_logo.svg') }}" alt="Logo" style="height: 60px; width: 60px; object-fit: contain; border-radius: 8px;">
        </div>
        
        <div id="error-alert" class="alert alert-danger" style="display: none;"></div>

        @if($errors->any())
            <div class="alert alert-danger" id="server-error-alert">
                @foreach($errors->all() as $error)
                    <p style="margin: 0;">{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="login-header">
            <h2><i class="fas fa-user-tie"></i> Judge Login</h2>
            <p>Enter your login code to login</p>
        </div>

        <form id="loginForm" method="POST" action="{{ url('/login') }}">
            @csrf
            <div class="form-group">
                <label for="login_code">Login Code</label>
                <div class="input-wrapper">
                    <input 
                        type="password" 
                        id="login_code" 
                        name="login_code" 
                        class="code-input"
                        placeholder="XXXXXX" 
                        maxlength="6" 
                        required
                        autofocus
                    >
                    <i class="fas fa-eye eye-icon" id="toggleCode" title="Hold to reveal"></i>
                </div>
                <small style="color: #666; display: block; margin-top: 0.5rem; text-align: center;">
                    Enter the 6-character code provided by admin
                </small>
            </div>
            
            <button type="submit" class="btn" id="btnLogin">
                <i class="fas fa-sign-in-alt"></i> Login
            </button>
        </form>
        
        <div class="login-footer">
            <a href="{{ route('landing') }}">
                <i class="fas fa-arrow-left"></i> Back to Home
            </a>
        </div>
    </div>
</div>

<script>
    const loginCodeInput = document.getElementById('login_code');
    const toggleCodeIcon = document.getElementById('toggleCode');
    const loginForm = document.getElementById('loginForm');
    const btnLogin = document.getElementById('btnLogin');
    let revealTimeout;

    // Force uppercase and alphanumeric characters for code
    loginCodeInput.addEventListener('input', function() {
        this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    });

    // Code Eye Icon Logic (Hold to reveal, click for split second)
    const revealCode = () => {
        loginCodeInput.type = 'text';
        toggleCodeIcon.classList.remove('fa-eye');
        toggleCodeIcon.classList.add('fa-eye-slash');
        clearTimeout(revealTimeout);
    };

    const hideCode = () => {
        loginCodeInput.type = 'password';
        toggleCodeIcon.classList.remove('fa-eye-slash');
        toggleCodeIcon.classList.add('fa-eye');
    };

    toggleCodeIcon.addEventListener('mousedown', revealCode);
    toggleCodeIcon.addEventListener('mouseup', hideCode);
    toggleCodeIcon.addEventListener('mouseleave', hideCode);

    // Touch support for mobile
    toggleCodeIcon.addEventListener('touchstart', revealCode);
    toggleCodeIcon.addEventListener('touchend', hideCode);

    toggleCodeIcon.addEventListener('click', function(e) {
        e.preventDefault();
        revealCode();
        revealTimeout = setTimeout(hideCode, 1000); // 1 second reveal
    });

    // Submit Animation
    loginForm.addEventListener('submit', function(e) {
        btnLogin.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Logging in...';
        setTimeout(function() {
            btnLogin.disabled = true;
        }, 0);
    });
</script>
@endsection
