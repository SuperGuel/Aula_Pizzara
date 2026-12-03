@extends('layouts.app')
@section('title', 'Entrar')
@section('content')
<div class="card narrow">
    <h1>Entrar</h1>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label>Correo <input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
        <label>Contraseña <input type="password" name="password" required></label>
        <label class="check"><input type="checkbox" name="remember" value="1"> Mantener sesión</label>
        <button>Entrar</button>
    </form>
    <p>¿No tienes cuenta? <a href="{{ route('register') }}">Regístrate</a></p>
</div>
@endsection
