<?php

namespace App\Http\Requests;

use App\Models\Workout;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBoxTvStandbyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Workout::class);
    }

    public function rules(): array
    {
        return [
            'active' => ['required', 'boolean'],
            'session_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }
}
