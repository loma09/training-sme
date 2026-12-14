@extends('member.layout')

@section('title', 'Masuk')

@section('content')
    <div class="login">
        <h1>Masuk sebagai member</h1>
        <p class="muted">Gunakan akun karyawan untuk membuka training yang ditugaskan.</p>
        <form method="post" action="{{ route('member.login') }}" class="login-form">
            @csrf
            <label for="email">Alamat email</label>
            <input type="email" id="email" name="email" autocomplete="username" value="{{ old('email') }}" required>
            @error('email') <p class="error" role="alert">{{ $message }}</p> @enderror
            <label for="password">Kata sandi</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>
            @error('password') <p class="error" role="alert">{{ $message }}</p> @enderror
            <button class="button" type="submit">Masuk</button>
        </form>
        <a class="staff-link" href="{{ url('/admin/login') }}">Masuk ke panel admin</a>
    </div>
@endsection
