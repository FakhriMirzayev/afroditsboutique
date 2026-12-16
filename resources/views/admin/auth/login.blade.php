@extends('admin.layout')

@section('title', 'Giriş')

@section('content')

  <main class="login-page">
    <div class="login-card">
      @php([$logoWidth, $logoHeight] = \App\Support\Brand::SYMBOLS['logo'])
      <svg class="login-logo" viewBox="0 0 {{ $logoWidth }} {{ $logoHeight }}" fill="currentColor" role="img" aria-label="Afrodit's Bouquet"><use href="{{ \App\Support\Brand::sprite() }}#logo" width="{{ $logoWidth }}" height="{{ $logoHeight }}"/></svg>

      <h1>İdarəetmə paneli</h1>
      <p class="login-sub">Davam etmək üçün hesabınıza daxil olun.</p>

      <form class="login-form" method="POST" action="{{ route('admin.login.post') }}">
        @csrf

        @if ($errors->any())
          <div class="login-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <label>
          Email
          <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </label>

        <label>
          Şifrə
          <input type="password" name="password" autocomplete="current-password" required>
        </label>

        <label class="login-remember">
          <input type="checkbox" name="remember" value="1">
          Bu cihazda yadda saxla
        </label>

        <button type="submit">Daxil ol</button>
      </form>
    </div>
  </main>

@endsection
