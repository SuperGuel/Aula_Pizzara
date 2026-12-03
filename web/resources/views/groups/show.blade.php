@extends('layouts.app')
@section('title', $group->name)
@section('content')
<h1>{{ $group->name }}</h1>
<p>Profesor: {{ $group->teacher->name }}
    @if($canManage) · Código para unirse: <strong class="code">{{ $group->code }}</strong>@endif</p>

<div class="card">
    <h2>Clases</h2>
    @forelse($group->lessons as $lesson)
        <div class="lesson">
            <span>{{ $lesson->title }} <small class="tag {{ $lesson->status }}">{{ str_replace('_', ' ', $lesson->status) }}</small></span>
            <span>
                @if($lesson->isLive())
                    <a class="btn" href="{{ route('lessons.room', $lesson) }}">Entrar al aula</a>
                    @if($canManage)
                        <form method="POST" action="{{ route('lessons.finish', $lesson) }}" class="inline">@csrf <button class="danger">Finalizar</button></form>
                    @endif
                @elseif($lesson->status === 'programada' && $canManage)
                    <form method="POST" action="{{ route('lessons.start', $lesson) }}" class="inline">@csrf <button>Iniciar clase</button></form>
                @endif
            </span>
        </div>
    @empty
        <p>No hay clases todavía.</p>
    @endforelse

    @if($canManage)
        <form method="POST" action="{{ route('lessons.store', $group) }}" class="row">
            @csrf
            <input name="title" placeholder="Título de la nueva clase" required>
            <button>Crear clase</button>
        </form>
    @endif
</div>

<div class="card">
    <h2>Alumnos ({{ $group->members->count() }})</h2>
    @forelse($group->members as $m)<div>{{ $m->name }}</div>@empty<p>Aún no se une nadie.</p>@endforelse
</div>
@endsection
