@props(['scheduleDate' => null, 'compact' => false])
@if($compact)
<nav class="editor-navigation" aria-label="Programação">
    <a class="back-link" href="{{ route('schedule', ['date' => $scheduleDate]) }}" data-workout-schedule>← Programação semanal</a>
</nav>
@else
<div class="environment-bar"><span class="eyebrow">GESTÃO DA BOX</span><div class="button-row"><a class="text-link" href="{{ route('workspace') }}">← Voltar à escolha de ambientes</a><a class="secondary-button" href="{{ route('coach.today') }}">Iniciar aula ↗</a></div></div>
<nav class="workspace-nav" aria-label="Gestão da Box"><a href="{{ route('manage.dashboard') }}" @class(['active' => request()->routeIs('dashboard', 'manage.dashboard')])>Visão geral</a><a href="{{ route('schedule', ['date' => $scheduleDate]) }}" @if($scheduleDate) data-workout-schedule @endif @class(['active' => request()->routeIs('schedule*')])>Programação semanal</a><a href="{{ route('workouts.create') }}" @class(['active' => request()->routeIs('workouts.create')])>Novo treino</a><a href="{{ route('workouts.index') }}" @class(['active' => request()->routeIs('workouts.index')])>Histórico de treinos</a><a href="{{ route('sessions.index') }}" @class(['active' => request()->routeIs('sessions.index')])>Sessões anteriores</a>@if(auth()->user()->role === 'admin')<a href="{{ route('box.settings') }}" @class(['active' => request()->routeIs('box.settings*')])>Configurações da Box</a>@endif</nav>
@endif
<x-feedback />
