@props(['box' => null, 'active' => false])
<section class="tv-standby" data-tv-standby-screen aria-label="Tela de espera" @if(! $active) hidden @endif>
    <section class="tv-standby-technique" data-standby-technique hidden>
        <h2>Técnica do dia</h2>
        <h3 data-standby-technique-title></h3>
    </section>
    <div class="tv-standby-main">
        <div class="tv-standby-clock-pane">
            <time class="tv-standby-clock" data-standby-clock aria-label="Horário da box">--:--:--</time>
        </div>
        <div class="tv-standby-identity">
            <img class="tv-standby-logo" data-standby-logo hidden alt="Logo da box">
            <strong class="tv-standby-name" data-standby-name>{{ $box?->name ?? 'BoxPulse' }}</strong>
        </div>
    </div>
</section>
