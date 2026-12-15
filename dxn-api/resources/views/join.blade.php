@php
    $brandPrimary = $brandPrimary ?? '#69163D';
    $brandSecondary = $brandSecondary ?? '#A6567A';
    $logoSrc = $logoUrl ?? asset('admin/brand/logo.png');
    $teamInitial = mb_substr($teamName, 0, 1);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تسجيل دخول المدير — {{ $teamName }}</title>
    <style>
        :root {
            --brand-primary: {{ $brandPrimary }};
            --brand-secondary: {{ $brandSecondary }};
            --brand-primary-dark: color-mix(in srgb, var(--brand-primary) 78%, black);
            --brand-primary-hover: color-mix(in srgb, var(--brand-primary) 85%, black);
            --brand-soft: color-mix(in srgb, var(--brand-primary) 7%, white);
            --brand-border: color-mix(in srgb, var(--brand-primary) 28%, white);
            --brand-text: #2A1420;
            --muted: #6E5A64;
        }
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: #F8F8F4; color: var(--brand-text); margin: 0; line-height: 1.8; }
        .layout { display: flex; min-height: 100vh; }
        /* Sign-in side (right in RTL, first in DOM like the admin login) */
        .signin { flex: 1 1 50%; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; gap: 16px; }
        .card { width: 100%; max-width: 28rem; background: #fff; border-radius: 24px; padding: 32px; text-align: center; box-shadow: 0 12px 40px rgba(42,20,32,.10); }
        .logo-wrap { position: relative; width: 112px; height: 112px; margin: 0 auto 16px; }
        .logo-initial { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; border-radius: 9999px; background: var(--brand-primary); color: #fff; font-size: 44px; font-weight: 700; }
        .logo-img { position: relative; width: 112px; height: 112px; border-radius: 9999px; object-fit: cover; background: #fff; box-shadow: 0 2px 8px rgba(42,20,32,.14); }
        h1 { color: var(--brand-primary); font-size: 24px; font-weight: 700; margin: 0 0 4px; }
        .team-name { font-weight: 700; color: var(--brand-primary); font-size: 17px; }
        .tagline { color: var(--muted); font-size: 14px; margin-top: 2px; }
        form { margin-top: 24px; display: flex; flex-direction: column; gap: 16px; text-align: right; }
        .field { position: relative; }
        .field svg { position: absolute; inset-inline-start: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); pointer-events: none; }
        .field input { width: 100%; border-radius: 12px; border: 1px solid var(--brand-border); background: #fff; padding: 12px 16px; padding-inline-start: 44px; font-size: 14px; color: var(--brand-text); outline: none; }
        .field input::placeholder { color: var(--muted); }
        .field input:focus { border-color: var(--brand-primary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--brand-primary) 18%, transparent); }
        .error { color: #C0392B; font-size: 14px; margin: 0; }
        .submit { width: 100%; border: 0; border-radius: 12px; background: var(--brand-primary); color: #fff; padding: 12px 24px; font-size: 16px; font-weight: 700; box-shadow: 0 4px 14px rgba(42,20,32,.18); cursor: pointer; }
        .submit:hover { background: var(--brand-primary-hover); }
        .submit:disabled { opacity: .6; cursor: wait; }
        .invite { background: var(--brand-soft); border: 1px solid var(--brand-border); padding: 14px 16px; border-radius: 12px; margin-top: 14px; text-align: right; }
        .invite .code-label { font-size: 14px; }
        .code-chip { display: inline-block; direction: ltr; background: #fff; border: 1px solid var(--brand-border); padding: 4px 12px; border-radius: 8px; font-weight: 700; color: var(--brand-primary); margin-top: 4px; }
        .note { color: #4a3d52; font-size: 14px; margin: 10px 0 0; text-align: right; }
        /* Promo side (gradient + phone, like the admin login) */
        .promo { position: relative; flex: 1 1 50%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 24px; overflow: hidden; padding: 40px 24px; background: linear-gradient(135deg, var(--brand-primary-dark), var(--brand-primary) 48%, var(--brand-secondary)); }
        .watermark { position: absolute; top: 50%; left: 50%; width: 130%; max-width: none; transform: translate(-50%,-50%); opacity: .08; mix-blend-mode: screen; pointer-events: none; }
        .promo-inner { position: relative; display: flex; flex-direction: column; align-items: center; gap: 24px; }
        .phone { width: 270px; height: 540px; border-radius: 44px; border: 6px solid #000; background: #000; padding: 6px; box-shadow: 0 24px 60px rgba(0,0,0,.35); }
        .phone-screen { position: relative; height: 100%; display: flex; flex-direction: column; overflow: hidden; border-radius: 36px; background: #F8F8F4; text-align: right; font-size: 12px; }
        .notch-bar { display: flex; height: 36px; align-items: center; justify-content: space-between; background: #fff; padding: 0 24px; font-size: 10px; font-weight: 700; }
        .notch { position: absolute; top: 0; left: 50%; transform: translateX(-50%); width: 112px; height: 24px; border-radius: 0 0 16px 16px; background: #000; }
        .game-bar { display: flex; align-items: center; justify-content: space-between; background: #fff; padding: 8px 16px; font-weight: 700; }
        .game-bar .xp { color: #8A5A14; } .game-bar .heart { color: #D64545; } .game-bar .streak { color: var(--brand-secondary); }
        .phone-body { flex: 1; overflow: hidden; padding: 12px 16px; }
        .welcome-row { display: flex; align-items: center; gap: 8px; }
        .welcome-row img { width: 36px; height: 36px; border-radius: 9999px; object-fit: cover; background: #fff; }
        .welcome-row .hello { color: var(--brand-primary); font-size: 12px; font-weight: 700; line-height: 1.5; }
        .welcome-row .hello small { display: block; color: var(--muted); font-size: 9px; font-weight: 400; }
        .lesson-card { margin-top: 12px; border-radius: 16px; background: #fff; padding: 12px; box-shadow: 0 2px 8px rgba(42,20,32,.06); }
        .lesson-card .badge { display: inline-block; border-radius: 9999px; background: color-mix(in srgb, var(--brand-secondary) 18%, white); color: var(--brand-primary); padding: 2px 10px; font-size: 9px; font-weight: 700; }
        .lesson-card h3 { margin: 6px 0 10px; font-size: 12px; font-weight: 700; }
        .progress { height: 8px; border-radius: 9999px; background: #f0e4ec; overflow: hidden; }
        .progress > div { height: 100%; width: 66%; background: var(--brand-primary); border-radius: 9999px; }
        .lesson-card small { color: var(--muted); font-size: 9px; }
        .scenarios-title { margin: 12px 0 8px; font-size: 12px; font-weight: 700; }
        .scenarios { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .scenario { display: flex; flex-direction: column; align-items: center; gap: 6px; border-radius: 12px; background: #fff; padding: 10px; box-shadow: 0 2px 8px rgba(42,20,32,.06); font-weight: 700; font-size: 10px; }
        .scenario .icon { display: flex; width: 32px; height: 32px; align-items: center; justify-content: center; border-radius: 9999px; background: color-mix(in srgb, var(--brand-secondary) 16%, white); color: var(--brand-primary); }
        .bottom-nav { display: flex; align-items: center; justify-content: space-around; border-top: 1px solid #f3e8ef; background: #fff; padding: 8px 0; font-size: 9px; }
        .bottom-nav .active { color: var(--brand-primary); font-weight: 700; }
        .bottom-nav .inactive { color: var(--muted); }
        .download-card { display: flex; width: 100%; max-width: 24rem; align-items: center; gap: 16px; border-radius: 16px; border: 1px solid rgba(255,255,255,.12); background: rgba(0,0,0,.32); padding: 16px; box-shadow: 0 20px 50px rgba(0,0,0,.30); backdrop-filter: blur(6px); }
        .download-card img { width: 76px; height: 76px; border-radius: 16px; background: #fff; padding: 4px; object-fit: cover; }
        .download-card .texts { flex: 1; text-align: right; }
        .download-card .title { color: #fff; font-size: 14px; font-weight: 700; }
        .download-card .sub { color: rgba(255,255,255,.72); font-size: 13px; }
        .download-btn { display: inline-flex; align-items: center; gap: 8px; margin-top: 8px; border-radius: 8px; background: #000; color: #fff; text-decoration: none; padding: 6px 12px; font-size: 13px; font-weight: 500; }
        .download-btn.disabled { opacity: .55; pointer-events: none; }
        @media (max-width: 767px) { .layout { flex-direction: column; } }
    </style>
</head>
<body>
<div class="layout">
    {{-- Sign-in side: manager login, same design as the admin login screen --}}
    <section class="signin">
        <div class="card">
            <div class="logo-wrap">
                <span class="logo-initial" aria-hidden="true">{{ $teamInitial }}</span>
                <img class="logo-img" src="{{ $logoSrc }}" alt="شعار {{ $teamName }}" onerror="this.remove()">
            </div>
            <h1>تسجيل دخول المدير</h1>
            <div class="team-name">{{ $teamName }}</div>
            @if(filled($teamTagline))
                <div class="tagline">{{ $teamTagline }}</div>
            @endif

            <form id="manager-login-form">
                <div class="field">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                    <input id="login" name="login" type="text" autocomplete="username" aria-label="البريد الإلكتروني أو الهاتف" placeholder="البريد الإلكتروني أو الهاتف" required>
                </div>
                <div class="field">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <input id="password" name="password" type="password" autocomplete="current-password" aria-label="كلمة المرور" placeholder="كلمة المرور" required>
                </div>
                <p id="login-error" class="error" role="alert" hidden></p>
                <button id="login-submit" class="submit" type="submit">تسجيل الدخول</button>
            </form>
        </div>

        @if(filled($dxnId))
        <div class="card" style="padding: 20px 32px;">
            <div class="invite" style="margin-top: 0;">
                <div class="code-label">انضم عبر القائد</div>
                <span class="code-chip">{{ $dxnId }}</span>
            </div>
            <p class="note">أدخل رقم القائد هذا عند التسجيل.</p>
        </div>
        @endif

        @if(filled($teamCode ?? null))
        <div class="card" style="padding: 20px 32px;">
            <div class="invite" style="margin-top: 0;">
                <div class="code-label">كود الجهة</div>
                <span class="code-chip">{{ $teamCode }}</span>
            </div>
            <p class="note">أدخل كود الجهة هذا في خانة «كود الجهة» عند التسجيل.</p>
        </div>
        @endif
    </section>

    {{-- Promo side: gradient from the tenant palette + app mockup + download --}}
    <section class="promo">
        <img class="watermark" src="{{ $logoSrc }}" alt="" aria-hidden="true" onerror="this.remove()">
        <div class="promo-inner">
            <div class="phone" aria-hidden="true">
                <div class="phone-screen">
                    <div class="notch"></div>
                    <div class="notch-bar"><span>9:41</span><span>5G</span></div>
                    <div class="game-bar">
                        <span class="xp">1250</span><span class="heart">4</span><span class="streak">5</span>
                    </div>
                    <div class="phone-body">
                        <div class="welcome-row">
                            <img src="{{ $logoSrc }}" alt="" onerror="this.remove()">
                            <div class="hello">مرحباً بك في {{ $teamName }}<small>هل أنت جاهز للانطلاق في رحلة تميّز جديدة؟</small></div>
                        </div>
                        <div class="lesson-card">
                            <span class="badge">المستوى الأول</span>
                            <h3>معرفة المنتج</h3>
                            <div class="progress"><div></div></div>
                            <small>أكملت 12 من 18 درساً</small>
                        </div>
                        <div class="scenarios-title">سيناريوهات التدريب</div>
                        <div class="scenarios">
                            <div class="scenario"><span class="icon">م</span>معركة المحادثة</div>
                            <div class="scenario"><span class="icon">✓</span>اختبار سريع</div>
                        </div>
                    </div>
                    <div class="bottom-nav">
                        <span class="active">التعلّم</span><span class="inactive">الترتيب</span><span class="inactive">حسابي</span>
                    </div>
                </div>
            </div>

            <div class="download-card">
                <img src="{{ $logoSrc }}" alt="" onerror="this.remove()">
                <div class="texts">
                    <div class="title">حمّل التطبيق</div>
                    <div class="sub">{{ $downloadUrl ? 'حمّل أحدث نسخة من التطبيق' : 'التطبيق متاح قريباً' }}</div>
                    @if(filled($downloadUrl))
                        <a class="download-btn" href="{{ $downloadUrl }}">تحميل التطبيق</a>
                    @else
                        <span class="download-btn disabled" role="link" aria-disabled="true">تحميل التطبيق</span>
                    @endif
                </div>
            </div>
        </div>
    </section>
</div>

<script>
    (function () {
        var form = document.getElementById('manager-login-form');
        var errorEl = document.getElementById('login-error');
        var submitBtn = document.getElementById('login-submit');
        var originalLabel = submitBtn.textContent;

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            errorEl.hidden = true;
            submitBtn.disabled = true;
            submitBtn.textContent = 'جارٍ تسجيل الدخول…';

            var login = document.getElementById('login').value.trim();
            var password = document.getElementById('password').value;

            fetch('/api/auth/login', {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ login: login, password: password })
            })
                .then(function (response) {
                    return response.json().catch(function () { return {}; }).then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function (result) {
                    if (!result.ok || !result.data.token || !result.data.user) {
                        throw new Error(result.data.message || 'تعذّر تسجيل الدخول');
                    }
                    if (result.data.user.role !== 'ADMIN') {
                        // Revoke the just-issued token, mirroring the admin web login.
                        fetch('/api/auth/logout', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Authorization': 'Bearer ' + result.data.token
                            }
                        }).catch(function () {});
                        throw new Error('هذا الحساب لا يملك صلاحية الإدارة');
                    }
                    localStorage.setItem('dxn_admin_token', result.data.token);
                    window.location.assign('/admin/');
                })
                .catch(function (error) {
                    errorEl.textContent = error.message || 'تعذّر تسجيل الدخول';
                    errorEl.hidden = false;
                })
                .finally(function () {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalLabel;
                });
        });
    })();
</script>
</body>
</html>
