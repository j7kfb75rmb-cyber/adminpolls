<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Опрос')</title>
    <style>
        body { margin:0; font:16px/1.5 system-ui, sans-serif; background:#f4f6f9; color:#1f2937; }
        main { max-width:720px; margin:32px auto; padding:0 16px; }
        .card { background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:24px; }
        .muted { color:#6b7280; }
        fieldset { border:1px solid #e5e7eb; border-radius:8px; margin:16px 0; padding:12px 16px; }
        legend { font-weight:600; padding:0 6px; }
        .req { color:#dc2626; }
        .opt { display:block; margin:6px 0; }
        .scale { display:flex; gap:12px; flex-wrap:wrap; }
        textarea, input[type=password] { width:100%; padding:10px; border:1px solid #d1d5db; border-radius:6px; font:inherit; box-sizing:border-box; }
        .error { color:#dc2626; font-size:14px; margin-top:6px; }
        button { padding:10px 20px; border:0; border-radius:6px; background:#2563eb; color:#fff; font:inherit; cursor:pointer; }
        button:disabled { background:#9ca3af; cursor:not-allowed; }
    </style>
</head>
<body>
<main>@yield('content')</main>
</body>
</html>