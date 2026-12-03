@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="login-wrap">
    <div class="card">
        <h1>Sign in</h1>
        <p class="muted" style="margin:6px 0 20px">Import and export product data in batches.</p>
        <form method="POST" action="{{ url('/login') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                @error('email')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
                @error('password')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field"><button class="btn" type="submit" style="width:100%">Sign in</button></div>
        </form>
    </div>
    <p class="demo-note">Demo accounts: admin@example.test and member@example.test, password <span class="mono">password</span>.</p>
</div>
@endsection
