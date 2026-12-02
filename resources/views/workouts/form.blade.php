@extends('layouts.app')
@section('title', $workout ? 'Editar treino' : 'Novo treino')
@section('content')

@if($workout && ! $box->modalities->contains('id', $workout->training_modality_id))<p class="notice">Modalidade desativada. Escolha uma modalidade ativa ou salve as alterações como rascunho.</p>@endif
@php
    $values = app(\App\Workouts\WorkoutDefinition::class)->forEditor($form, session()->getOldInput());
    $structure = $values['structure'] ?? 'full';
    $types = ['warmup' => 'Aquecimento', 'skill' => 'Técnica', 'workout' => 'WOD'];
    $newWorkout = ! $workout && ! session()->hasOldInput();
    $byType = collect($values['blocks'] ?? [])->keyBy('type');
@endphp
<x-workouts.navigation :schedule-date="$values['scheduled_for']" :compact="true" />
<div class="page-heading editor-heading"><h1>{{ $workout ? 'Editar treino' : 'Novo treino' }}</h1></div>
<form method="POST" action="{{ $workout ? route('workouts.update', $workout) : route('workouts.store') }}" id="workout-editor" class="workout-form" data-workout-form
    data-editor-version="{{ $workout?->edit_version ?? 0 }}" data-workout-modality="{{ $modality->slug }}"
    data-is-published="{{ $workout?->status === 'published' ? '1' : '0' }}"
    data-library-url="{{ route('loads.index') }}" data-library-store-url="{{ route('loads.store') }}"
    data-analysis-url="{{ route('loads.analyze') }}"
    @if($workout) data-editor-edit-url="{{ route('workouts.edit', $workout) }}" data-editor-preview-url="{{ route('workouts.preview', ['workout' => $workout, 'draft' => $workout->hasUnpublishedChanges() ? 1 : null]) }}" @endif>
    @csrf @if($workout) @method('PUT') @endif
    <input type="hidden" name="expected_edit_version" value="{{ $workout?->edit_version ?? 0 }}">
    <input type="hidden" name="editor_write_id" value="{{ \Illuminate\Support\Str::uuid() }}">
    <input type="hidden" name="structure" value="{{ $structure }}" data-workout-structure>
    <section class="form-panel editor-basics">
        <div class="field-grid">
            <label>Data da aula<input type="date" name="scheduled_for" value="{{ $values['scheduled_for'] }}" required min="2000-01-01" max="2100-12-31"></label>
            <label>Modalidade<select name="training_modality_id" data-editor-modality>
                @foreach($modalities as $option)
                    @php($available = $box->modalities->contains($option))
                    <option value="{{ $option->id }}" data-slug="{{ $option->slug }}" data-available="{{ (int) $available }}" data-name="{{ $option->name }}" @selected($option->id === $modality->id)>{{ $option->name }}{{ $available ? '' : ' (desativada)' }}</option>
                @endforeach
            </select></label>
            <label>Nome do treino (opcional)<input name="title" value="{{ $values['title'] ?? '' }}" maxlength="160" placeholder="Ex.: Engine Day"></label>
        </div>
        <fieldset class="optional-stages">
            <legend>Etapas da aula</legend>
            <div class="button-row">
            @foreach($types as $type => $label)
                <label class="stage-toggle">
                    <input type="checkbox" data-block-toggle="{{ $type }}" aria-controls="editor-stage-{{ $type }}" @checked($byType->has($type) || ($newWorkout && $type === 'workout') || ($structure === 'main' && $type === 'workout'))>
                    <span>{{ $label }}</span>
                </label>
            @endforeach
            </div>
        </fieldset>
    </section>
    @php($position = 0)
    @foreach($types as $type => $label)
        @php($block = $byType->get($type, ['type' => $type, 'timer_type' => 'none']))
        @php($enabled = $structure === 'main' ? $type === 'workout' : ($byType->has($type) || ($newWorkout && $type === 'workout')))
        @php($index = $enabled ? $position++ : 100 + $loop->index)
        <fieldset id="editor-stage-{{ $type }}" class="stage-fields" data-stage="{{ $type }}" @disabled(! $enabled) @if(! $enabled) hidden @endif><x-workouts.block-fields :index="$index" :block="$block" :modality="$modality" :label="$label" :expanded="$enabled && $index === 0" /></fieldset>
    @endforeach
    <div class="editor-save-panel form-panel">
        <div>
            <strong data-save-publication>{{ $workout?->status === 'published' ? ($workout->hasUnpublishedChanges() ? 'Publicado · rascunho de alterações' : 'Publicado') : 'Rascunho' }}</strong>
            <p data-save-feedback role="status" aria-live="polite">{{ $workout?->status === 'draft' ? 'Rascunho salvo.' : '' }}</p>
            <button type="button" class="text-button" data-save-retry hidden>Tentar novamente</button>
            <button type="button" class="text-button" data-save-backup hidden>Baixar minhas alterações</button>
            <a class="text-link" data-save-latest target="_blank" rel="noopener" hidden>Abrir revisão atual</a>
        </div>
        <div class="button-row editor-actions">
            <button type="submit" class="secondary-button compact" name="editor_intent" value="draft">Salvar rascunho</button>
            <button type="button" class="secondary-button compact" data-open-tv-preview aria-haspopup="dialog" aria-controls="tv-preview">Prévia da TV</button>
            <button type="submit" class="primary-button compact" name="editor_intent" value="publish" data-editor-publish @if(! $box->modalities->contains($modality)) hidden @endif>{{ $workout?->status === 'published' ? 'Republicar treino' : 'Publicar treino' }}</button>
            <details class="editor-more-actions">
                <summary>Mais ações</summary>
                <div class="button-row">
                    <button type="submit" class="secondary-button compact" name="editor_intent" value="preview">Salvar e pré-visualizar</button>
                    <a class="text-link" data-editor-preview target="_blank" rel="noopener" hidden>Ver pré-visualização salva</a>
                </div>
            </details>
        </div>
    </div>
    <script type="application/json" data-timer-registry>@json(\App\Workouts\TimerConfiguration::registry())</script>
    <datalist id="skill-suggestions">@foreach(['Snatch', 'Clean', 'Clean & Jerk', 'Deadlift', 'Squat', 'Pull-up', 'Muscle-up', 'HSPU', 'Handstand Walk', 'Toes to Bar'] as $skill)<option value="{{ $skill }}">@endforeach</datalist>
    <datalist id="station-suggestions">@foreach(['SkiErg', 'Sled Push', 'Sled Pull', 'Burpee Broad Jumps', 'Row', 'Farmers Carry', 'Sandbag Lunges', 'Wall Balls', 'Running'] as $exercise)<option value="{{ $exercise }}">@endforeach</datalist>
</form>
<x-workouts.presentation-check :box="$box" :modality="$modality->name" :preparation="$values['presentation_options']['preparation_seconds'] ?? null" form-id="workout-editor" />
<x-workouts.load-library :is-admin="auth()->user()->role === 'admin'" />
@endsection
