@extends('layouts.app')

@section('title', 'Judge Login')

@section('content')
<style>
    /* ── Page shell ─────────────────────────────────────────────── */
    .login-page {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #F5F5F0;
        padding: 1.5rem;
    }

    /* ── Card ───────────────────────────────────────────────────── */
    .login-card {
        background: #fff;
        border-radius: 20px;
        padding: 2.5rem 2.25rem;
        width: 100%;
        max-width: 440px;
        box-shadow: 0 12px 48px rgba(0,0,0,0.10);
        border: 1px solid #e8e8e8;
        animation: cardIn .45s cubic-bezier(.22,.68,0,1.2) both;
    }

    @keyframes cardIn {
        from { opacity: 0; transform: translateY(24px) scale(.97); }
        to   { opacity: 1; transform: translateY(0)    scale(1); }
    }

    /* ── Header ─────────────────────────────────────────────────── */
    .login-logo {
        display: flex;
        justify-content: center;
        margin-bottom: 1.4rem;
    }
    .login-logo img {
        height: 60px;
        width:  60px;
        object-fit: contain;
        border-radius: 10px;
    }

    .login-header {
        text-align: center;
        margin-bottom: 2rem;
    }
    .login-header h2 {
        color: #040D12;
        font-size: 1.65rem;
        font-weight: 700;
        margin-bottom: 0.4rem;
        letter-spacing: -.3px;
    }
    .login-header h2 i {
        margin-right: .35rem;
        color: #040D12;
    }
    .login-header p {
        color: #777;
        font-size: 0.88rem;
        margin: 0;
    }

    /* ── OTP grid ───────────────────────────────────────────────── */
    .otp-label {
        display: block;
        text-align: center;
        font-size: .82rem;
        font-weight: 600;
        color: #444;
        letter-spacing: .6px;
        text-transform: uppercase;
        margin-bottom: 1rem;
    }

    .otp-grid {
        display: flex;
        justify-content: center;
        gap: .65rem;
        margin-bottom: .8rem;
    }

    .otp-box {
        width:  52px;
        height: 58px;
        border: 2px solid #ddd;
        border-radius: 12px;
        background: #fafafa;
        text-align: center;
        font-size: 1.55rem;
        font-weight: 700;
        color: #040D12;
        caret-color: transparent;   /* hide caret; we manage focus visually */
        text-transform: uppercase;
        letter-spacing: 0;
        transition: border-color .18s, box-shadow .18s, transform .12s;
        outline: none;
        -webkit-appearance: none;
        appearance: none;
    }

    /* Show only a bullet when "hidden" */
    .otp-box.hidden-char {
        -webkit-text-security: disc;
        text-security: disc;
    }

    .otp-box:focus {
        border-color: #040D12;
        box-shadow: 0 0 0 3px rgba(4,13,18,.12);
        background: #fff;
        transform: translateY(-2px);
    }

    .otp-box.filled {
        border-color: #040D12;
        background: #fff;
    }

    .otp-hint {
        text-align: center;
        font-size: .8rem;
        color: #999;
        margin-bottom: 1.6rem;
    }

    /* ── Reveal toggle ──────────────────────────────────────────── */
    .reveal-row {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: .45rem;
        margin-bottom: 1.5rem;
        font-size: .82rem;
        color: #666;
        cursor: pointer;
        user-select: none;
    }
    .reveal-row i {
        font-size: .95rem;
    }
    .reveal-row:hover { color: #040D12; }

    /* ── Submit button ──────────────────────────────────────────── */
    .btn-login {
        width: 100%;
        padding: .85rem;
        background: #040D12;
        color: #fff;
        border: none;
        border-radius: 12px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        letter-spacing: .3px;
        transition: background .18s, transform .12s, box-shadow .18s;
    }
    .btn-login:hover:not(:disabled) {
        background: #1a2a35;
        transform: translateY(-1px);
        box-shadow: 0 6px 20px rgba(4,13,18,.18);
    }
    .btn-login:disabled {
        opacity: .65;
        cursor: not-allowed;
    }

    /* ── Footer link ────────────────────────────────────────────── */
    .login-footer {
        text-align: center;
        margin-top: 1.6rem;
        padding-top: 1.4rem;
        border-top: 1px solid #eee;
    }
    .login-footer a {
        color: #888;
        text-decoration: none;
        font-size: .88rem;
        font-weight: 500;
        transition: color .15s;
    }
    .login-footer a:hover { color: #040D12; }

    /* ── Responsive ─────────────────────────────────────────────── */
    @media (max-width: 420px) {
        .otp-box { width: 44px; height: 50px; font-size: 1.3rem; border-radius: 10px; }
        .otp-grid { gap: .45rem; }
        .login-card { padding: 2rem 1.25rem; }
    }
</style>

<div class="login-page">
    <div class="login-card">

        {{-- Logo --}}
        <div class="login-logo">
            <img src="{{ asset('ts_logo.svg') }}" alt="Logo">
        </div>

        {{-- Server-side validation errors --}}
        <div id="error-alert" class="alert alert-danger" style="display:none;"></div>
        @if($errors->any())
            <div class="alert alert-danger">
                @foreach($errors->all() as $error)
                    <p style="margin:0;">{{ $error }}</p>
                @endforeach
            </div>
        @endif

        {{-- Header --}}
        <div class="login-header">
            <h2><i class="fas fa-user-tie"></i> Judge Login</h2>
            <p>Enter your 6-character login code below</p>
        </div>

        {{-- Form --}}
        <form id="loginForm" method="POST" action="{{ url('/login') }}">
            @csrf
            {{-- Hidden field that receives the assembled code before submit --}}
            <input type="hidden" name="login_code" id="login_code">

            <span class="otp-label">Login Code</span>

            {{-- 6 individual character boxes --}}
            <div class="otp-grid" id="otpGrid">
                @for ($i = 0; $i < 6; $i++)
                    <input
                        type="text"
                        class="otp-box hidden-char"
                        maxlength="1"
                        inputmode="text"
                        autocomplete="off"
                        spellcheck="false"
                        data-index="{{ $i }}"
                        id="otp_{{ $i }}"
                        {{ $i === 0 ? 'autofocus' : '' }}
                    >
                @endfor
            </div>

            <p class="otp-hint">Enter the 6-character code provided by the admin</p>

            {{-- Reveal toggle --}}
            <div class="reveal-row" id="revealToggle" title="Hold to reveal code">
                <i class="fas fa-eye" id="revealIcon"></i>
                <span id="revealLabel">Hold to reveal</span>
            </div>

            <button type="submit" class="btn-login" id="btnLogin">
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
(function () {
    const boxes       = Array.from(document.querySelectorAll('.otp-box'));
    const hiddenInput = document.getElementById('login_code');
    const loginForm   = document.getElementById('loginForm');
    const btnLogin    = document.getElementById('btnLogin');
    const revealToggle = document.getElementById('revealToggle');
    const revealIcon  = document.getElementById('revealIcon');
    const revealLabel = document.getElementById('revealLabel');

    let isRevealed = false;

    /* ── helpers ───────────────────────────────────────────────── */
    const sanitize = ch => ch.toUpperCase().replace(/[^A-Z0-9]/g, '');

    const setValue = (box, char) => {
        box.value = char;
        box.classList.toggle('filled', char !== '');
    };

    const assembleCode = () => boxes.map(b => b.value).join('');

    const setReveal = reveal => {
        isRevealed = reveal;
        boxes.forEach(b => b.classList.toggle('hidden-char', !reveal));
        revealIcon.className  = reveal ? 'fas fa-eye-slash' : 'fas fa-eye';
        revealLabel.textContent = reveal ? 'Hide code' : 'Hold to reveal';
    };

    /* ── keyboard navigation ───────────────────────────────────── */
    boxes.forEach((box, idx) => {

        /* Select all text on focus so typing replaces it */
        box.addEventListener('focus', () => box.select());

        box.addEventListener('keydown', e => {
            if (e.key === 'Backspace') {
                e.preventDefault();
                if (box.value !== '') {
                    setValue(box, '');
                } else if (idx > 0) {
                    setValue(boxes[idx - 1], '');
                    boxes[idx - 1].focus();
                }
                return;
            }

            if (e.key === 'ArrowLeft' && idx > 0) {
                e.preventDefault(); boxes[idx - 1].focus(); return;
            }
            if (e.key === 'ArrowRight' && idx < boxes.length - 1) {
                e.preventDefault(); boxes[idx + 1].focus(); return;
            }
        });

        box.addEventListener('input', e => {
            /* Handle multi-char input (IME, autocomplete) */
            const raw = sanitize(box.value);

            if (raw.length === 0) { setValue(box, ''); return; }

            /* If more than 1 char arrived (e.g. paste via input event), distribute */
            if (raw.length > 1) {
                distributeChars(raw, idx);
                return;
            }

            setValue(box, raw);
            if (idx < boxes.length - 1) boxes[idx + 1].focus();
        });
    });

    /* ── paste ─────────────────────────────────────────────────── */
    document.getElementById('otpGrid').addEventListener('paste', e => {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text');
        const focusedIdx = boxes.findIndex(b => b === document.activeElement);
        distributeChars(sanitize(text), focusedIdx >= 0 ? focusedIdx : 0);
    });

    function distributeChars(str, startIdx) {
        const chars = str.slice(0, boxes.length - startIdx).split('');
        chars.forEach((ch, i) => setValue(boxes[startIdx + i], ch));
        const nextEmpty = boxes.findIndex((b, i) => i >= startIdx && b.value === '');
        if (nextEmpty !== -1) boxes[nextEmpty].focus();
        else boxes[Math.min(startIdx + chars.length, boxes.length - 1)].focus();
    }

    /* ── reveal (hold-to-show) ─────────────────────────────────── */
    revealToggle.addEventListener('mousedown',  () => setReveal(true));
    revealToggle.addEventListener('mouseup',    () => setReveal(false));
    revealToggle.addEventListener('mouseleave', () => setReveal(false));
    revealToggle.addEventListener('touchstart', e => { e.preventDefault(); setReveal(true); });
    revealToggle.addEventListener('touchend',   () => setReveal(false));

    /* Single click → reveal for 1.2 s */
    revealToggle.addEventListener('click', () => {
        setReveal(true);
        setTimeout(() => setReveal(false), 1200);
    });

    /* ── submit ────────────────────────────────────────────────── */
    loginForm.addEventListener('submit', function (e) {
        const code = assembleCode();

        if (code.length < 6) {
            e.preventDefault();
            const errDiv = document.getElementById('error-alert');
            errDiv.textContent = 'Please fill in all 6 characters of your login code.';
            errDiv.style.display = 'block';
            boxes.find(b => b.value === '')?.focus();
            return;
        }

        /* Write assembled code into the hidden field */
        hiddenInput.value = code;

        btnLogin.innerHTML  = '<i class="fas fa-spinner fa-spin"></i> Logging in…';
        btnLogin.disabled   = true;
    });
})();
</script>
@endsection
