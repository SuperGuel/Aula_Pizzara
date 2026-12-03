@extends('layouts.app')
@section('title', 'Mi panel')
@section('content')
<h1>Mi panel</h1>

@if($live->isNotEmpty())
<div class="card live">
    <h2>Clases en vivo ahora</h2>
    @foreach($live as $lesson)
        <p>{{ $lesson->group->name }} — {{ $lesson->title }}
            <a class="btn" href="{{ route('lessons.room', $lesson) }}">Entrar al aula</a></p>
    @endforeach
</div>
@endif

<div class="card">
    <h2>Mis grupos</h2>
    @forelse($groups as $group)
        <p><a href="{{ route('groups.show', $group) }}">{{ $group->name }}</a>
            <small>Profesor: {{ $group->teacher->name }}</small></p>
    @empty
        <p>Todavía no tienes grupos.</p>
    @endforelse
</div>

@if(auth()->user()->canTeach())
<div class="card">
    <h2>Crear un grupo</h2>
    <form method="POST" action="{{ route('groups.store') }}" class="row">
        @csrf
        <input name="name" placeholder="Nombre del grupo" required>
        <button>Crear</button>
    </form>
</div>
@else
<div class="card">
    <h2>Unirme a un grupo</h2>
    <form method="POST" action="{{ route('groups.join') }}" class="row">
        @csrf
        <input name="code" placeholder="Código de 6 letras" maxlength="8" required>
        <button>Unirme</button>
    </form>
</div>
@endif
@endsection
