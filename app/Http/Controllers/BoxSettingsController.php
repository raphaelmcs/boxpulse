<?php

namespace App\Http\Controllers;

use App\Actions\UpdateBoxSettings;
use App\Http\Requests\UpdateBoxSettingsRequest;
use App\Models\TrainingModality;
use App\Support\BoxTvLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class BoxSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        abort_unless($request->user()->role === 'admin', 403);

        $box = $request->user()->box()->firstOrFail();

        return response()->view('settings.box', [
            'box' => $box,
            'timezones' => timezone_identifiers_list(),
            'modalities' => TrainingModality::orderBy('id')->get(),
            'tvLink' => BoxTvLink::url($box),
            'tvPresence' => BoxTvLink::presence($box),
        ], headers: ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function update(UpdateBoxSettingsRequest $request, UpdateBoxSettings $update): RedirectResponse
    {
        try {
            $update->handle($request->user(), $request->validated(), $request->file('logo'));
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('box.settings'));
        }

        $message = match (true) {
            $request->hasFile('logo') => 'Logo salva e configurações atualizadas.',
            $request->boolean('remove_logo') => 'Logo removida e configurações atualizadas.',
            default => 'Identidade da box atualizada com sucesso.',
        };

        return to_route('box.settings')->with('success', $message);
    }
}
