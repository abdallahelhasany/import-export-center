<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · Abdallah Elhasany</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Archivo:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<header class="site-header"><div class="inner"><a class="wordmark" href="/">Abdallah Elhasany<span>Import Export Center</span></a></div></header>
<div class="error-page">
    <div class="card">
        <div class="error-code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p class="muted">@yield('message')</p>
        <a class="btn" href="/">Back to the app</a>
    </div>
</div>
<footer class="site-footer"><div class="inner"><span>Abdallah Elhasany | عبدالله الحسني</span><span>Import Export Center</span></div></footer>
</body>
</html>
