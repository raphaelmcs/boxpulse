<?php

namespace App\Actions;

use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use App\Support\BoxTvStandby;
use App\Workouts\BoxModalities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ControlBoxTvStandby
{
    public function handle(User $actor, bool $active, ?int $completedSessionId = null): bool
    {
        Gate::forUser($actor)->authorize('viewAny', Workout::class);

        return DB::transaction(function () use ($actor, $active, $completedSessionId): bool {
            $box = BoxModalities::lock($actor);
            if ($active && $completedSessionId === null && BoxTvStandby::isActive($box)) {
                return true;
            }

            $session = $active && $completedSessionId !== null
                ? $this->completedSessionWithTechnique($actor, $completedSessionId)
                : null;

            BoxTvStandby::clearSession($box, $session?->id);
            if ($session && ! $session->tv_standby) {
                $session->tv_standby = true;
                $session->version++;
                $session->save();
            }

            $box->tv_standby = $active;
            if ($box->isDirty('tv_standby')) {
                $box->save();
            }

            return $active;
        }, 3);
    }

    private function completedSessionWithTechnique(User $actor, int $sessionId): ?WorkoutSession
    {
        $session = WorkoutSession::whereKey($sessionId)->lockForUpdate()->firstOrFail();
        Gate::forUser($actor)->authorize('control', $session);
        if ($session->status !== 'completed') {
            throw ValidationException::withMessages(['session_id' => 'Selecione uma aula concluída para exibir a técnica.']);
        }

        return filled($session->timers()->where('block_type', 'skill')->value('title')) ? $session : null;
    }
}
