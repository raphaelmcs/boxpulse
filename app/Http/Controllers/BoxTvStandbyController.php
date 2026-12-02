<?php

namespace App\Http\Controllers;

use App\Actions\ControlBoxTvStandby;
use App\Http\Requests\UpdateBoxTvStandbyRequest;
use App\Models\Workout;
use App\Support\BoxTvStandby;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BoxTvStandbyController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Workout::class);

        return $this->respond(BoxTvStandby::isActive($request->user()->box()->firstOrFail()));
    }

    public function update(UpdateBoxTvStandbyRequest $request, ControlBoxTvStandby $control): JsonResponse
    {
        $sessionId = $request->validated('session_id');

        return $this->respond($control->handle($request->user(), $request->boolean('active'), $sessionId === null ? null : (int) $sessionId));
    }

    private function respond(bool $active): JsonResponse
    {
        return response()->json(['active' => $active])->header('Cache-Control', 'private, no-store');
    }
}
