@extends('layouts.app')
@section('title', $lesson->title)
@section('main-class', 'wide')
@section('content')
<div class="roomhead">
    <div>
        <h1>{{ $lesson->title }}</h1>
        <small>{{ $lesson->group->name }} · tú eres: <strong>{{ $role }}</strong></small>
    </div>
    <div id="conn" class="tag">conectando…</div>
</div>

<div class="board-area">
    <div class="board-wrap">
        <canvas id="board" width="1600" height="900"></canvas>
        <div id="lock" class="lock">Pide el lápiz para dibujar</div>
    </div>

    <aside class="side">
        <div class="card">
            <h3>Lápiz</h3>
            <p id="holder">Libre</p>
            <div class="row">
                <button id="btn-request">Pedir lápiz</button>
                <button id="btn-release" class="secondary" hidden>Soltar lápiz</button>
            </div>
            @if($role === 'profesor')
                <button id="btn-revoke" class="danger">Quitar lápiz al que lo tiene</button>
            @endif
            <h4>En cola</h4>
            <ol id="queue" class="queue"></ol>
        </div>
        <div class="card">
            <h3>Herramientas</h3>
            <label>Color <input type="color" id="color" value="#1d4ed8"></label>
            <label>Grosor <input type="range" id="width" min="2" max="30" value="4"></label>
            <label class="check"><input type="checkbox" id="eraser"> Borrador</label>
            @if($role === 'profesor')
                <button id="btn-clear" class="danger">Limpiar pizarra</button>
            @endif
        </div>
        <p id="msg" class="hint"></p>
    </aside>
</div>

<script>
    window.AULA = {
        lessonId: {{ $lesson->id }},
        ticketUrl: @json(route('lessons.ticket', $lesson)),
        csrf: @json(csrf_token()),
        isTeacher: @json($role === 'profesor'),
    };
</script>
<script src="{{ asset('js/pizarra.js') }}"></script>
@endsection
