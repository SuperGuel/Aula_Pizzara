@extends('layouts.app')
@section('title', 'Administración')
@section('content')
<h1>Usuarios</h1>
<div class="card">
    @foreach($users as $u)
        <form method="POST" action="{{ route('admin.role', $u) }}" class="lesson">
            @csrf @method('PATCH')
            <span>{{ $u->name }} <small>{{ $u->email }}</small></span>
            <span>
                <select name="role">
                    @foreach(\App\Models\User::ROLES as $r)
                        <option value="{{ $r }}" @selected($u->role === $r)>{{ $r }}</option>
                    @endforeach
                </select>
                <button>Guardar</button>
            </span>
        </form>
    @endforeach
</div>
@endsection
