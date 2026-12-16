<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Админ-панель') — Опросы</title>
    <style>
        :root { --bg:#f4f6f9; --card:#fff; --text:#1f2937; --muted:#6b7280; --primary:#2563eb; --danger:#dc2626; --ok:#16a34a; --border:#e5e7eb; }
        * { box-sizing: border-box; }
        body { margin:0; font:16px/1.5 system-ui, sans-serif; background:var(--bg); color:var(--text); }
        header { background:var(--card); border-bottom:1px solid var(--border); padding:12px 24px; display:flex; align-items:center; gap:24px; }
        header nav { display:flex; gap:16px; flex:1; }
        header a { color:var(--text); text-decoration:none; }
        header a:hover { color:var(--primary); }
        main { max-width:1100px; margin:24px auto; padding:0 16px; }
        .card { background:var(--card); border:1px solid var(--border); border-radius:8px; padding:24px; }
        .page-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; }
        .page-head h1 { margin:0; }
        .alert { padding:12px 16px; border-radius:6px; margin-bottom:16px; }
        .alert-success { background:#dcfce7; color:#166534; }
        .alert-error { background:#fee2e2; color:#991b1b; }
        label { display:block; margin:12px 0 4px; font-weight:600; }
        input[type=text], input[type=password], input[type=url], input[type=number], input[type=datetime-local], select, textarea {
        .btn { display:inline-block; padding:10px 18px; border:0; border-radius:6px; background:var(--primary); color:#fff; font:inherit; cursor:pointer; text-decoration:none; }
        .btn-secondary { background:#e5e7eb; color:var(--text); }
        .btn-danger { background:var(--danger); }
        .btn-sm { padding:5px 10px; font-size:14px; }
        .btn-link { background:none; color:var(--primary); padding:0; }
        .field-error { color:var(--danger); font-size:14px; margin-top:4px; }
        .muted { color:var(--muted); }
        table { width:100%; border-collapse:collapse; }
        th, td { text-align:left; padding:10px 12px; border-bottom:1px solid var(--border); }
        th { color:var(--muted); font-weight:600; font-size:14px; }
        .actions { display:flex; gap:8px; justify-content:flex-end; }
        .actions form { margin:0; }
        .pagination { display:flex; gap:6px; margin-top:16px; }
        .pagination a, .pagination span { padding:6px 12px; border:1px solid var(--border); border-radius:6px; text-decoration:none; color:var(--text); background:var(--card); }
        .pagination .current { background:var(--primary); color:#fff; border-color:var(--primary); }
        .pagination .disabled { color:var(--muted); }
        textarea { min-height:100px; }
        .notice { background:#eff6ff; color:#1e40af; padding:12px 16px; border-radius:6px; margin-bottom:16px; }
        .filters { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; margin-bottom:16px; }
        .filters > div { min-width:160px; flex:1; }
        .filters label { margin-top:0; font-size:14px; }
        .q-card { border:1px solid var(--border); border-radius:8px; padding:16px; margin-bottom:16px; background:#fafafa; }
        .q-head { display:flex; gap:8px; align-items:center; margin-bottom:8px; }
        .spacer { flex:1; }
        .opt-row { display:flex; gap:8px; margin-bottom:6px; align-items:center; }
        .opt-row input[type=text] { flex:1; }
        .row { display:flex; gap:16px; flex-wrap:wrap; }
        .row > div { flex:1; min-width:180px; }
        .checkbox-label { display:flex; gap:8px; align-items:center; font-weight:400; margin:12px 0; }
        .badge { display:inline-block; padding:2px 10px; border-radius:999px; font-size:13px; }
        .badge-draft { background:#e5e7eb; color:#374151; }
        .badge-published { background:#dcfce7; color:#166534; }
        .badge-closed { background:#fee2e2; color:#991b1b; }
    </style>
</head>
@stack('scripts')<body>
@auth
    <header>
        <strong>Опросы</strong>
        <nav>
            <a href="{{ route('admin.dashboard') }}">Главная</a>
            <a href="{{ route('admin.polls.index') }}">Опросы</a>
            <a href="{{ route('admin.categories.index') }}">Категории</a>
                        <a href="{{ route('admin.audit.index') }}">Журнал</a>
            @can('viewAny', App\Models\ApiToken::class)
                <a href="{{ route('admin.api-tokens.index') }}">API-токены</a>
            @endcan
        </nav>
        <span class="muted">{{ auth()->user()->name }} ({{ auth()->user()->role->value === 'admin' ? 'администратор' : 'аналитик' }})</span>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="btn btn-link">Выйти</button>
        </form>
    </header>
@endauth
<main>
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif
    @yield('content')
</main>
</body>
</html>
