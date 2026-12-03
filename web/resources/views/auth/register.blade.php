@extends('layouts.app')
@section('title', 'Registro')
@section('content')
<div class="card narrow">
    <h1>Crear cuenta</h1>
    <form method="POST" action="{{ route('register') }}">
        @csrf
        <label>Nombre <input name="name" value="{{ old('name') }}" required autofocus></label>
        <label>Correo <input type="email" name="email" value="{{ old('email') }}" required></label>
        <label>Contraseña (mínimo 8) <input type="password" name="password" required></label>
        <label>Repite la contraseña <input type="password" name="password_confirmation" required></label>
        <button>Registrarme</button>
    </form>
    <p>Las cuentas nuevas son de alumno. Si eres profesor, pide a un administrador que cambie tu rol.</p>
    <p><a href="{{ route('login') }}">Ya tengo cuenta</a></p>
</div>
@endsection
