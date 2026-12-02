<?php

namespace App\Actions;

use App\Models\Box;
use App\Models\SessionCommand;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\BoxTvStandby;
use App\Timers\SessionState;
use App\Workouts\BoxModalities;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ControlWorkoutSession
{
    public function __construct(private SessionState $state) {}

    /** @return array{session: WorkoutSession, conflict: ?string} */
    public function claim(User $actor, WorkoutSession $session, string $client, bool $takeover): array
    {
        Gate::forUser($actor)->authorize('control', $session);

        return DB::transaction(function () use ($actor, $session, $client, $takeover): array {
            $locked = WorkoutSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now('UTC');
            $this->state->synchronize($locked, $now);
            if ($locked->status !== 'active' && ! $locked->tv_standby) {
                return $this->result($locked, 'Esta aula já foi encerrada.');
            }
            if ($locked->controller_client_id !== $client && $locked->controller_lease_expires_at?->greaterThan($now) && ! $takeover) {
                return $this->result($locked, 'Outra aba controla esta aula. Use Assumir controle para transferir.');
            }
            if ($locked->controller_client_id !== $client) {
                $locked->version++;
            }
            $locked->controller_client_id = $client;
            $locked->controller_user_id = $actor->id;
            $locked->controller_lease_expires_at = $now->addSeconds(config('boxpulse.controller_lease_seconds'));
            $locked->save();

            return $this->result($locked);
        }, 3);
    }

    /** @return array{session: WorkoutSession, conflict: ?string} */
    public function handle(User $actor, WorkoutSession $session, array $data): array
    {
        Gate::forUser($actor)->authorize('control', $session);
        $hash = hash('sha256', json_encode([$actor->id, $data['client_id'], $data['action'], (int) $data['expected_version'], (bool) ($data['confirmation'] ?? false)], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $session, $data, $hash): array {
            $box = BoxModalities::lock($actor);
            $locked = WorkoutSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now('UTC');
            $this->state->synchronize($locked, $now);
            $existing = $locked->commands()->where('command_id', $data['command_id'])->first();
            if ($existing) {
                return $this->result($locked, hash_equals($existing->request_hash, $hash) ? null : 'Identificador de comando já utilizado com outros dados.');
            }
            $action = $data['action'];
            if ($locked->status !== 'active' && ! ($action === 'show_workout' && $locked->tv_standby)) {
                return $this->result($locked, 'A aula já foi encerrada. Prepare uma nova sessão para recomeçar.');
            }
            if ($locked->controller_client_id !== $data['client_id'] || (int) $locked->controller_user_id !== $actor->id || ! $locked->controller_lease_expires_at?->greaterThan($now)) {
                return $this->result($locked, 'O controle desta aba expirou ou foi transferido.');
            }
            if ($locked->version !== (int) $data['expected_version']) {
                return $this->result($locked, 'O estado foi atualizado em outra operação. Confira a tela e tente novamente.');
            }
            if (in_array($action, ['show_standby', 'show_workout'], true)) {
                $this->changeTvDisplay($box, $locked, $action === 'show_standby');

                return $this->recordCommand($actor, $locked, $data['command_id'], $action, $hash);
            }
            $timer = $locked->timers()->where('position', $locked->current_position)->firstOrFail();
            if (in_array($action, ['start', 'resume', 'next', 'previous', 'complete_block'], true) && ! $locked->hasExecutionActivity() && ! $actor->box->offersModality($locked->workout->training_modality_id)) {
                return $this->result($locked, 'Modalidade desativada. Reative-a antes de iniciar esta aula pendente.');
            }
            if (in_array($action, ['start', 'resume', 'next', 'previous', 'complete_block'], true) && ! $locked->hasExecutionActivity()
                && $locked->workout->status === 'published' && $locked->workout_version !== $locked->workout->content_version) {
                return $this->result($locked, 'O treino foi atualizado. Prepare a versão publicada atual antes de iniciar esta aula pendente.');
            }
            if ($action === 'start' || $action === 'resume') {
                $this->requireState($timer->state, $action === 'start' ? ['idle'] : ['paused']);
                $this->state->start($timer, $now);
                $locked->started_at ??= $now;
            } elseif ($action === 'pause') {
                $this->requireState($timer->state, ['preparing', 'running']);
                $this->state->pause($timer, $now);
            } elseif ($action === 'reset') {
                if (! ($data['confirmation'] ?? false)) {
                    throw ValidationException::withMessages(['confirmation' => 'Confirme o reinício do timer.']);
                }
                $timer->state = 'idle';
                $timer->elapsed_ms = 0;
                $timer->started_at = null;
                $timer->effective_started_at = null;
                $timer->paused_at = null;
                $timer->finished_at = null;
                $timer->save();
            } elseif ($action === 'complete_block') {
                $this->requireState($timer->state, ['idle', 'preparing', 'running', 'paused']);
                $this->state->complete($timer, $now);
            } elseif (in_array($action, ['next', 'previous'], true)) {
                $position = $locked->current_position + ($action === 'next' ? 1 : -1);
                if (! $locked->timers()->where('position', $position)->exists()) {
                    throw ValidationException::withMessages(['action' => 'Não existe outra etapa nesta direção.']);
                }
                if ($action === 'next' && $timer->state !== 'completed') {
                    $this->state->complete($timer, $now);
                } elseif ($action === 'previous' && in_array($timer->state, ['preparing', 'running'], true)) {
                    $this->state->pause($timer, $now);
                }
                $locked->current_position = $position;
            } elseif (in_array($action, ['finish', 'cancel'], true)) {
                if ($action === 'finish' && ! $locked->isFinalStageComplete()) {
                    throw ValidationException::withMessages(['action' => 'Conclua a última etapa antes de finalizar a aula.']);
                }
                if ($action === 'cancel' && ! in_array($timer->state, ['completed', 'cancelled'], true)) {
                    $this->state->complete($timer, $now, 'cancelled');
                }
                $locked->status = $action === 'cancel' ? 'cancelled' : 'completed';
                $locked->active_workout_id = null;
                $locked->finished_at = $now;
                $locked->controller_lease_expires_at = null;
            } else {
                throw ValidationException::withMessages(['action' => 'Comando inválido.']);
            }

            return $this->recordCommand($actor, $locked, $data['command_id'], $action, $hash);
        }, 3);
    }

    private function changeTvDisplay(Box $box, WorkoutSession $session, bool $showStandby): void
    {
        if ($showStandby || $box->tv_standby) {
            BoxTvStandby::clearSession($box, $session->id);
        }
        if ($box->tv_standby) {
            $box->tv_standby = false;
            $box->save();
        }

        $session->tv_standby = $showStandby ? true : null;
        if ($session->status !== 'active') {
            $session->controller_lease_expires_at = null;
        }
    }

    /** @return array{session: WorkoutSession, conflict: ?string} */
    private function recordCommand(User $actor, WorkoutSession $session, string $commandId, string $action, string $hash): array
    {
        $session->version++;
        $session->save();

        $command = new SessionCommand;
        $command->workout_session_id = $session->id;
        $command->command_id = $commandId;
        $command->action = $action;
        $command->request_hash = $hash;
        $command->result_version = $session->version;
        $command->save();
        Log::info('workout_session.command', ['box_id' => $session->box_id, 'session_id' => $session->id, 'user_id' => $actor->id, 'action' => $action, 'version' => $session->version]);

        return $this->result($session);
    }

    private function requireState(string $state, array $allowed): void
    {
        if (! in_array($state, $allowed, true)) {
            throw ValidationException::withMessages(['action' => 'Comando indisponível no estado atual.']);
        }
    }

    private function result(WorkoutSession $session, ?string $conflict = null): array
    {
        return ['session' => $session->load('timers'), 'conflict' => $conflict];
    }
}
