<?php

namespace App\Support;

use App\Models\Box;
use App\Models\TimerSession;
use App\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Builder;

class BoxTvStandby
{
    public static function isActive(Box $box): bool
    {
        return $box->tv_standby || WorkoutSession::where('box_id', $box->id)->where('tv_standby', true)->exists();
    }

    public static function technique(Box $box): ?TimerSession
    {
        if (! $box->tv_standby) {
            return null;
        }

        return TimerSession::where('box_id', $box->id)->where('block_type', 'skill')
            ->whereHas('session', fn (Builder $query) => $query->where('tv_standby', true))
            ->orderBy('position')->first(['id', 'title', 'text_style']);
    }

    /** Release the selected presentation while holding the box lock. */
    public static function clearSession(Box $box, ?int $exceptSessionId = null): void
    {
        $session = WorkoutSession::where('box_id', $box->id)->where('tv_standby', true)
            ->when($exceptSessionId !== null, fn ($query) => $query->whereKeyNot($exceptSessionId))
            ->lockForUpdate()->first();

        if ($session) {
            $session->tv_standby = null;
            if ($session->status !== 'active') {
                $session->controller_lease_expires_at = null;
            }
            $session->version++;
            $session->save();
        }
    }
}
