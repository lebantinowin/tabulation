@extends('layouts.app')

@section('title', 'Site Admin')

@section('content')
<style>
    .site-admin { max-width: 560px; margin: 1.5rem auto 0; }
    .site-admin .account { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.5rem; }
    .site-admin .account > i {
        display: grid; place-items: center; flex: none; width: 3.5rem; height: 3.5rem;
        background: var(--color-btn); color: white; border-radius: 12px; font-size: 1.4rem;
    }
    .site-admin h1 { margin: 0; line-height: 1.25; }
    .site-admin .account > div { flex: 1; min-width: 0; }
    .site-admin .account input {
        padding: 0; border: 0; background: transparent; color: var(--color-muted);
        font-size: inherit; text-overflow: ellipsis;
    }
    .site-admin .card { padding: clamp(1.2rem, 4vw, 2rem); }
    .site-admin h2 { font-size: 1.25rem; margin-bottom: 1.4rem; }
    .site-admin .password-field { position: relative; }
    .site-admin .password-field input { padding-right: 3.5rem; }
    .site-admin .password-field input[aria-invalid="true"] { border-color: var(--color-danger); }
    .site-admin .reveal {
        position: absolute; right: .25rem; top: 50%; transform: translateY(-50%);
        width: 3rem; height: 100%; color: var(--color-muted); cursor: pointer;
    }
    .site-admin .reveal:hover { color: var(--color-btn); }
    .site-admin .hint, .site-admin .error { font-size: .85rem; color: var(--color-muted); margin-top: .4rem; }
    .site-admin .error { color: var(--color-danger); }
    .site-admin .actions { margin-top: 1.6rem; gap: 1rem; align-items: center; flex-wrap: wrap; }
    .site-admin .actions a { color: var(--color-muted); padding: .6rem; }
    .site-admin .actions a:hover { color: var(--color-btn); text-decoration: underline; }
    @media (max-width: 480px) {
        .site-admin .actions { flex-direction: column; gap: .4rem; }
        .site-admin .actions .btn { width: 100%; }
    }
</style>

<main class="site-admin">
    <form method="POST" action="{{ route('superadmin.password.update') }}">
        @csrf
        @method('PUT')
        <header class="account">
            <i class="fas fa-user-shield" aria-hidden="true"></i>
            <div>
                <h1>Site Admin</h1>
                <input type="email" id="sa_email" name="email" autocomplete="username" readonly
                       aria-label="Superadmin email" value="{{ auth()->user()->email }}">
            </div>
        </header>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif

        <div class="card">
            <h2>Change Password</h2>

            @foreach(['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $field => $label)
                <div class="form-group">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <div class="password-field">
                        <input type="password" id="{{ $field }}" name="{{ $field }}" required
                               autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}"
                               @if($field === 'password') minlength="16" @endif
                               aria-describedby="{{ $field }}-help" aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}">
                        <button type="button" class="reveal" aria-controls="{{ $field }}"
                                aria-label="Show {{ strtolower($label) }}" aria-pressed="false">
                            <i class="fas fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div id="{{ $field }}-help">
                        @if($field === 'password')
                            <p class="hint">Use at least 16 characters, up to 72 bytes.</p>
                        @endif
                        @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
            @endforeach

            @if(config('session.driver') === 'database')
                <p class="hint">You’ll stay signed in here. Other devices will be signed out.</p>
            @endif
            <div class="actions">
                <button type="submit" class="btn btn-primary">Change Password</button>
                <a href="{{ route('admin.dashboard') }}">Cancel</a>
            </div>
        </div>
    </form>
</main>

<script>
    document.querySelectorAll('.site-admin .reveal').forEach(button => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.getAttribute('aria-controls'));
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.querySelector('i').classList.toggle('fa-eye', !show);
            button.querySelector('i').classList.toggle('fa-eye-slash', show);
        });
    });
</script>
@endsection
