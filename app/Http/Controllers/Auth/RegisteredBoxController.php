<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RegisterBox;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterBoxRequest;
use App\Models\TrainingModality;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredBoxController extends Controller
{
    public function create(): View
    {
        return view('auth.register', ['timezones' => timezone_identifiers_list(), 'modalities' => TrainingModality::orderBy('id')->get()]);
    }

    public function store(RegisterBoxRequest $request, RegisterBox $register): RedirectResponse
    {
        try {
            $user = $register->handle($request->validated(), $request->file('logo'));
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('register'));
        }
        Auth::login($user);
        $request->session()->regenerate();

        return to_route('workspace')->with('success', $user->box->logo_path ? 'Box cadastrada e logo salva.' : 'Box cadastrada com sucesso.');
    }
}
