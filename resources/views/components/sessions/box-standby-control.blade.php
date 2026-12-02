@props(['active' => false, 'sessionId' => null])
<div data-box-standby-control="{{ route('coach.tv-standby.show') }}" data-standby-active="{{ (int) $active }}" data-standby-poll-ms="{{ config('boxpulse.poll_interval_ms') }}"
    @if($sessionId !== null) data-standby-session-id="{{ $sessionId }}" @endif>
    <button class="secondary-button" type="button">{{ $active ? 'Sair da tela de espera' : 'Exibir tela de espera' }}</button>
    <p class="input-hint box-standby-feedback" role="status"></p>
</div>
