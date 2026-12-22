<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Masuk — Rekap Gas</title>
    <script defer src="{{ asset('assets/js/cdn.min.js') }}"></script>
    @include('layouts.partials.stylesheet')
</head>
<body class="auth-page">

    <div class="auth-box">
        <div class="auth-brand">
            <div class="brand-icon">⛽</div>
            <h1>LPG 3KG</h1>
            <p>Rekap &amp; Manajemen</p>
        </div>

        <div class="auth-card">
            <h2>Masuk ke Sistem</h2>

            @if($errors->any())
            <div class="notice notice-danger">❌ {{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login') }}" class="stack">
                @csrf

                <div>
                    <label class="field-label" for="username">Username</label>
                    <input type="text" id="username" name="username" value="{{ old('username') }}" class="field-input"
                           placeholder="Masukkan username" autocomplete="username" autofocus required>
                </div>

                <div>
                    <label class="field-label" for="password">Password</label>
                    <div class="input-wrap" x-data="{ show: false }">
                        <input :type="show ? 'text' : 'password'" type="password" id="password" name="password" class="field-input"
                               placeholder="Masukkan password" autocomplete="current-password" required>
                        <button type="button" class="input-eye" @click="show = !show" aria-label="Tampilkan password">
                            <span x-text="show ? '🙈' : '👁'">👁</span>
                        </button>
                    </div>
                </div>

                <label class="auth-check">
                    <input type="checkbox" name="remember"> Ingat saya
                </label>

                <button type="submit" class="btn-primary">Masuk →</button>
            </form>
        </div>

        <p class="auth-foot">&copy; {{ date('Y') }}</p>
    </div>

</body>
</html>
