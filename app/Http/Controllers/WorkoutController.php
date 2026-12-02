<?php

namespace App\Http\Controllers;

use App\Actions\DeleteWorkout;
use App\Actions\SaveWorkout;
use App\Http\Requests\WorkoutRequest;
use App\Models\TrainingModality;
use App\Models\Workout;
use App\Workouts\WorkoutDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WorkoutController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Workout::class);
        $filter = $request->validate(['modality' => ['nullable', 'exists:training_modalities,slug']]);
        $today = now($request->user()->box->timezone)->toDateString();
        $query = Workout::with('modality')->where('scheduled_for', '<', $today)->orderByDesc('scheduled_for')->orderByDesc('id');
        if (! empty($filter['modality'])) {
            $query->whereHas('modality', fn ($q) => $q->where('slug', $filter['modality']));
        }

        return view('workouts.history', ['box' => $request->user()->box, 'workouts' => $query->paginate(20)->withQueryString(), 'modalities' => TrainingModality::all(), 'filter' => $filter['modality'] ?? '']);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Workout::class);
        $data = $request->validate(['modality' => ['nullable', 'exists:training_modalities,slug'], 'structure' => ['nullable', 'in:full,main'], 'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31']]);
        $box = $request->user()->box;
        $modalities = $box->modalities->sortBy('id')->values();
        $modality = $modalities->firstWhere('slug', $data['modality'] ?? $modalities->first()?->slug);
        abort_unless($modality, 404);
        $oldModality = $request->old('training_modality_id');
        if (is_scalar($oldModality)) {
            $modality = $modalities->find($oldModality) ?? $modality;
        }
        $form = ['training_modality_id' => $modality->id, 'structure' => $data['structure'] ?? 'full', 'scheduled_for' => $data['date'] ?? now($box->timezone)->toDateString(), 'status' => 'draft'];

        return view('workouts.form', ['box' => $box, 'workout' => null, 'form' => $form, 'modality' => $modality, 'modalities' => $modalities]);
    }

    public function store(WorkoutRequest $request, SaveWorkout $save): RedirectResponse|JsonResponse
    {
        $workout = $save->handle($request->user(), $request->workoutData(), editor: $request->editorWrite());
        if ($request->editorWrite() && $request->expectsJson()) {
            return $this->editorResponse($workout);
        }

        return to_route($request->boolean('preview_after_save') ? 'workouts.preview' : 'workouts.show', ['workout' => $workout, 'draft' => $request->boolean('preview_after_save') && $workout->hasUnpublishedChanges() ? 1 : null])->with('success', 'Treino salvo com sucesso.');
    }

    public function edit(Request $request, Workout $workout, WorkoutDefinition $definition): View
    {
        Gate::authorize('update', $workout);
        $workout->load('blocks.stations', 'modality');
        $box = $request->user()->box;
        $form = $definition->forEditing($workout);
        $modality = TrainingModality::findOrFail($form['training_modality_id']);
        $modalities = $box->modalities->sortBy('id')->values();
        if (! $modalities->contains($modality)) {
            $modalities->push($modality);
        }
        $oldModality = $request->old('training_modality_id');
        if (is_scalar($oldModality)) {
            $modality = $modalities->find($oldModality) ?? $modality;
        }

        return view('workouts.form', ['box' => $box, 'workout' => $workout, 'form' => $form, 'modality' => $modality, 'modalities' => $modalities]);
    }

    public function update(WorkoutRequest $request, Workout $workout, SaveWorkout $save): RedirectResponse|JsonResponse
    {
        $updated = $save->handle($request->user(), $request->workoutData(), $workout, $request->editorWrite());
        if ($request->editorWrite() && $request->expectsJson()) {
            return $this->editorResponse($updated);
        }

        return to_route($request->boolean('preview_after_save') ? 'workouts.preview' : 'workouts.show', ['workout' => $updated, 'draft' => $request->boolean('preview_after_save') && $updated->hasUnpublishedChanges() ? 1 : null])->with('success', 'Treino atualizado com sucesso.');
    }

    public function show(Request $request, Workout $workout): View
    {
        Gate::authorize('view', $workout);

        return view('workouts.show', ['box' => $request->user()->box, 'workout' => $workout->load('modality', 'blocks.stations')]);
    }

    private function editorResponse(Workout $workout): JsonResponse
    {
        return response()->json([
            'version' => $workout->edit_version,
            'published' => $workout->status === 'published',
            'has_draft' => $workout->hasUnpublishedChanges(),
            'schedule_url' => route('schedule', ['date' => $workout->scheduled_for->toDateString()]),
            'update_url' => route('workouts.update', $workout),
            'edit_url' => route('workouts.edit', $workout),
            'preview_url' => route('workouts.preview', ['workout' => $workout, 'draft' => $workout->hasUnpublishedChanges() ? 1 : null]),
        ]);
    }

    public function destroy(Request $request, Workout $workout, DeleteWorkout $delete): RedirectResponse
    {
        Gate::authorize('delete', $workout);
        $request->validate(['confirmation' => ['accepted']]);
        $date = $workout->scheduled_for->toDateString();
        $delete->handle($request->user(), $workout);

        return to_route('schedule', ['date' => $date])->with('success', 'Treino excluído.');
    }
}
