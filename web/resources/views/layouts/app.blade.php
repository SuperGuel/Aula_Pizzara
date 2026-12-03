<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Aula Sync')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="top">
    <a class="brand" href="{{ route('panel') }}">Aula Sync</a>
    @auth
        <nav>
            @if(auth()->user()->isAdmin())<a href="{{ route('admin') }}">Administración</a>@endif
            <span class="who">{{ auth()->user()->name }} ({{ auth()->user()->role }})</span>
            <form method="POST" action="{{ route('logout') }}" class="inline">@csrf <button class="link">Salir</button></form>
        </nav>
    @endauth
</header>
<main class="@yield('main-class')">
    @if(session('status'))<div class="ok">{{ session('status') }}</div>@endif
    @if($errors->any())
        <div class="bad">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    @yield('content')
</main>
</body>
</html>
