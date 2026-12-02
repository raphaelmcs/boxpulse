@extends('layouts.app')
@section('title', 'Resumo da sessão')
@section('workspace', 'coach')
@section('content')
<x-sessions.navigation />
<div class="page-heading"><p class="eyebrow">RESUMO DA AULA · SESSÃO #{{ $session->id }}</p><h1>{{ $session->title }}<span>.</span></h1><p class="hero-copy">{{ $session->superseded_by_id ? 'Sessão substituída' : ['active' => 'Aula ativa ou preparada', 'completed' => 'Aula concluída', 'cancelled' => 'Aula cancelada'][$session->status] }} · {{ $session->modality_name }} · {{ $session->scheduled_for->format('d/m/Y') }}</p><a class="secondary-button" href="{{ route('sessions.control', $session) }}">Abrir painel da aula</a></div>
<section class="form-panel"><p>{{ $session->workout_version === null ? 'Conteúdo preservado da preparação original.' : 'Conteúdo preservado da versão '.$session->workout_version.' do treino.' }}</p>@if($session->superseded_by_id)<p><a class="text-link" href="{{ route('sessions.control', $session->superseded_by_id) }}">Abrir sessão substituta →</a></p>@endif<p>Início: {{ $session->started_at?->setTimezone($box->timezone)->format('d/m/Y H:i:s') ?? 'Ainda não iniciada' }}</p><p>Encerramento: {{ $session->finished_at?->setTimezone($box->timezone)->format('d/m/Y H:i:s') ?? 'Em aberto' }}</p><p class="input-hint">{{ $box->timezone }} · O conteúdo desta sessão é preservado independentemente das edições do treino.</p></section>
<div class="workout-blocks summary-blocks">@foreach($session->timers as $timer)<article class="display-block"><p class="eyebrow">ETAPA {{ $timer->position + 1 }} · {{ $timer->block_type }}</p><h2>{{ $timer->title ?: ['warmup' => 'Aquecimento', 'skill' => 'Técnica / força', 'workout' => 'Principal'][$timer->block_type] }}</h2><p class="muted">{{ ['idle' => 'Não iniciada', 'preparing' => 'Preparação', 'running' => 'Em execução', 'paused' => 'Pausada', 'completed' => 'Finalizada', 'cancelled' => 'Cancelada'][$timer->state] }} · Acumulado persistido: {{ number_format($timer->elapsed_ms / 1000, 1, ',', '.') }} s (inclui preparação)</p><div class="exercise-description">{{ $timer->description }}</div><x-workouts.suggested-loads :loads="$timer->suggested_loads" /></article>@endforeach</div>
<div class="button-row">
    @if($showStandbyControl)<x-sessions.box-standby-control :active="$tvStandby" :session-id="$session->id" />@endif
    <a class="primary-button compact" href="{{ route('coach.today') }}">Iniciar outra aula →</a><a class="secondary-button" href="{{ route('coach.today') }}">Voltar ao Modo Aula</a>
</div>
@endsection
