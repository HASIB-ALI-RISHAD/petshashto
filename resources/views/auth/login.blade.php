@extends('layouts.app')

@section('title', 'Sign In — Petshashto')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="ps-frame p-4 p-lg-5">
                <span class="ps-tag ps-tag-pine mb-2">REAL EMAIL &amp; PASSWORD AUTH</span>
                <h1 class="ps-serif fs-2 mb-1">Welcome back</h1>
                <p class="small ps-muted mb-4">Sign in to access your Pet Parent, Veterinarian, or Admin portal.</p>

                <form method="POST" action="{{ route('login.attempt') }}">
                    @csrf
                    <div class="mb-3">
                        <label for="email" class="form-label small fw-semibold">Email Address</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus class="form-control">
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label small fw-semibold">Password</label>
                        <input id="password" type="password" name="password" required class="form-control">
                    </div>

                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" @checked(old('remember'))>
                        <label class="form-check-label small" for="remember">Keep me signed in</label>
                    </div>

                    <button type="submit" class="btn ps-btn-pine w-100 py-2">Sign In</button>
                </form>

                <div class="text-center small ps-muted mt-4">
                    Need an account? <a href="{{ route('register') }}" class="fw-semibold" style="color:var(--ps-pine);">Register as Pet Parent or Veterinarian</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
