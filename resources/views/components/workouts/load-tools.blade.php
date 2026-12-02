@props(['entries' => [], 'legacy' => null, 'prefix' => null])
<details class="editor-options" data-load-editor @if($entries || $legacy) open @endif>
    <summary>Cargas sugeridas</summary>
    <div class="editor-options-body">
        <div class="button-row">
            <button type="button" class="secondary-button" data-load-analyze>Identificar movimentos</button>
            <a class="text-link" href="#workout-load-library" data-open-library>Ver biblioteca</a>
        </div>
        <div class="load-review" data-load-review hidden></div>
        <p class="input-hint" role="status" data-load-feedback></p>
        <div data-load-list></div>
        <details class="editor-options">
            <summary>Adicionar carga manual</summary>
            <div class="button-row equipment-buttons editor-options-body" data-equipment-buttons aria-label="Equipamentos"></div>
        </details>
        @if($prefix)
        <details class="editor-options" @if($legacy) open @endif>
            <summary>Referências cadastradas no formato anterior</summary>
            <div class="editor-options-body">
                <label>Equipamento ou referência<input name="{{ $prefix }}[suggested_loads][equipment]" value="{{ $legacy['equipment'] ?? '' }}" maxlength="80"></label>
                <div class="load-inputs">@foreach(\App\Workouts\SuggestedLoads::LEVELS as $key => $label)<label>{{ $label }}<input name="{{ $prefix }}[suggested_loads][{{ $key }}]" value="{{ $legacy[$key] ?? '' }}" maxlength="60" placeholder="Ex.: 22/16 ou 40/30 kg"></label>@endforeach</div>
                <label>Unidade para números isolados<select name="{{ $prefix }}[suggested_loads][unit]"><option value="">Sem unidade adicional</option>@foreach(['kg', 'lb'] as $unit)<option value="{{ $unit }}" @selected(($legacy['unit'] ?? '') === $unit)>{{ $unit }}</option>@endforeach</select></label>
            </div>
        </details>
        @endif
        <script type="application/json" data-load-initial>@json($entries)</script>
    </div>
</details>
