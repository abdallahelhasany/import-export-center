<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Import Export Center') · Abdallah Elhasany</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Archivo:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="site-header">
    <div class="inner">
        <a class="wordmark" href="{{ route('imports.index') }}">Abdallah Elhasany<span>Import Export Center</span></a>
        @auth
            <nav class="nav" aria-label="Main">
                <a href="{{ route('imports.index') }}" @class(['active' => request()->routeIs('imports.index', 'imports.show', 'imports.mapping')])>Imports</a>
                <a href="{{ route('imports.create') }}" @class(['active' => request()->routeIs('imports.create')])>New import</a>
                <a href="{{ route('exports.create') }}" @class(['active' => request()->routeIs('exports.*')])>Export</a>
                <a href="{{ route('products.index') }}" @class(['active' => request()->routeIs('products.*')])>Products</a>
            </nav>
            <div class="userbox">
                <span>{{ auth()->user()->name }}@if (auth()->user()->is_admin) &middot; admin @endif</span>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn quiet sm" type="submit">Sign out</button></form>
            </div>
        @endauth
    </div>
</header>
<main>
    @if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
    @if ($errors->has('run') || $errors->has('mapping') && ! request()->routeIs('imports.mapping'))
        <div class="alert" role="alert">{{ $errors->first('run') ?: $errors->first('mapping') }}</div>
    @endif
    @yield('content')
</main>
<footer class="site-footer">
    <div class="inner">
        <span>Abdallah Elhasany | عبدالله الحسني</span>
        <span>Import Export Center</span>
    </div>
</footer>
@stack('scripts')
</body>
</html>
