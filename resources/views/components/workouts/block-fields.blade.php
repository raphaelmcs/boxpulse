@props(['index', 'block', 'modality', 'label', 'expanded' => false])
@php
    $block = app(\App\Workouts\WorkoutDurationInput::class)->editor($block);
    $type = $block['type'];
    $formats = \App\Workouts\TimerConfiguration::formats($modality->slug, $type);
    $defaults = \App\Workouts\TimerConfiguration::defaults();
    $prefix = "blocks[$index]";
    $timerType = $block['timer_type'] ?? 'none';
@endphp
<details class="block-editor" @if($expanded) open @endif data-block-editor>
    <summary><strong>{{ $label }}</strong></summary>
    <div class="block-fields">
        <script type="application/json" data-text-initial>@json($block['text_style'] ?? [])</script>
        <input type="hidden" name="{{ $prefix }}[type]" value="{{ $type }}">

        <div class="editor-writing">
            <label>Conteúdo do treino<textarea name="{{ $prefix }}[description]" rows="6" maxlength="20000" data-edit-text="description" placeholder="Ex.: 10 burpees&#10;15 agachamentos">{{ $block['description'] ?? '' }}</textarea></label>
            <x-workouts.text-tools field="description" />
        </div>

        <section class="editor-timer" aria-label="Cronômetro">
            <div class="field-grid">
                <label>Cronômetro<select name="{{ $prefix }}[timer_type]" data-timer-type>
                    @foreach($formats as $value => $format)
                        <option value="{{ $value }}" @selected($timerType === $value)>{{ $value === 'none' ? 'Sem cronômetro' : $format }}</option>
                    @endforeach
                </select></label>
                <div class="duration-minutes-field" data-timer-duration>
                    <label><span data-duration-label>Duração (minutos)</span><input type="number" name="{{ $prefix }}[duration_minutes]" value="{{ $block['duration_minutes'] }}" min="0" max="1440" step="1" inputmode="numeric"></label>
                    <details class="duration-extra" @if((int) $block['duration_extra_seconds'] > 0) open @endif>
                        <summary>Adicionar segundos</summary>
                        <label>Segundos adicionais<input type="number" name="{{ $prefix }}[duration_extra_seconds]" value="{{ $block['duration_extra_seconds'] }}" min="0" max="59" step="1" inputmode="numeric"></label>
                    </details>
                </div>
                @foreach(['interval_seconds' => ['Intervalo (segundos)', 1, 86400], 'work_seconds' => ['Trabalho (segundos)', 1, 86400], 'rest_seconds' => ['Descanso (segundos)', 0, 86400], 'rounds' => ['Rounds', 1, 1000]] as $key => [$parameterLabel, $min, $max])
                    <label data-timer-setting="{{ $key }}">{{ $parameterLabel }}<input type="number" name="{{ $prefix }}[timer_settings][{{ $key }}]" value="{{ $block['timer_settings'][$key] ?? $defaults[$key] ?? '' }}" min="{{ $min }}" max="{{ $max }}" inputmode="numeric"></label>
                @endforeach
            </div>
            <details class="editor-options timer-options-editor" data-timer-advanced>
                <summary>Ajustes do cronômetro</summary>
                <div class="field-grid editor-options-body">
                    <label data-timer-setting="preparation_seconds">Contagem antes de começar (segundos)<input type="number" name="{{ $prefix }}[timer_settings][preparation_seconds]" value="{{ $block['timer_settings']['preparation_seconds'] ?? $defaults['preparation_seconds'] }}" min="0" max="60" inputmode="numeric"></label>
                    <label data-timer-setting="transition_seconds">Transição (segundos)<input type="number" name="{{ $prefix }}[timer_settings][transition_seconds]" value="{{ $block['timer_settings']['transition_seconds'] ?? '' }}" min="0" max="3600" inputmode="numeric"></label>
                    <label data-timer-setting="stop_at_cap">Quando atingir o limite<select name="{{ $prefix }}[timer_settings][stop_at_cap]"><option value="1" @selected(($block['timer_settings']['stop_at_cap'] ?? true))>Finalizar</option><option value="0" @selected(! ($block['timer_settings']['stop_at_cap'] ?? true))>Sinalizar e continuar</option></select></label>
                </div>
            </details>
        </section>

        <x-workouts.load-tools :entries="$block['load_entries'] ?? []" :legacy="$block['suggested_loads'] ?? null" :prefix="$type === 'workout' ? $prefix : null" />
        <details class="editor-options" data-stations-editor @if(! empty($block['stations']) || $timerType === 'circuit') open @endif>
            <summary>Estações <span data-stations-count></span></summary>
            <div class="editor-options-body">
                <div data-stations-list>
                    @foreach($block['stations'] ?? [] as $stationIndex => $station)
                        <x-workouts.station-fields :index="$index" :station-index="$stationIndex" :station="$station" />
                    @endforeach
                </div>
                <template data-station-template><x-workouts.station-fields :index="$index" station-index="__INDEX__" /></template>
                <div class="button-row">
                    <button type="button" class="secondary-button" data-station-add>Adicionar estação</button>
                    <button type="button" class="text-button" data-hyrox-template @if($modality->slug !== 'hyrox') hidden @endif>Usar as 8 estações do HYROX</button>
                </div>
                <p class="input-hint" data-station-feedback role="status"></p>
            </div>
        </details>
        <details class="editor-options" @if(! empty($block['title']) || ! empty($block['notes'])) open @endif>
            <summary>Título e observações</summary>
            <div class="editor-options-body">
                <label>Título da etapa (opcional)<input name="{{ $prefix }}[title]" value="{{ $block['title'] ?? '' }}" maxlength="160" @if($type === 'skill') list="skill-suggestions" @endif data-edit-text="title"></label>
                <x-workouts.text-tools field="title" />
                <label>Observações (opcional)<textarea name="{{ $prefix }}[notes]" rows="2" maxlength="5000" data-edit-text="notes">{{ $block['notes'] ?? '' }}</textarea></label>
                <x-workouts.text-tools field="notes" />
            </div>
        </details>
    </div>
</details>
