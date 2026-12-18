<?php

namespace App\Http\Requests\Api;

use App\Models\Activity;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in([Activity::TYPE_RUN, Activity::TYPE_WALK])],
            'distance_m' => ['required', 'integer', 'min:1', 'max:200000'],
            'duration_seconds' => ['required', 'integer', 'min:1', 'max:86400'],
            'steps' => ['nullable', 'integer', 'min:0', 'max:200000'],
            'calories' => ['nullable', 'numeric', 'min:0', 'max:20000'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'share_with_community' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'distance_m.required' => 'Jarak (meter) wajib diisi.',
            'duration_seconds.required' => 'Durasi (detik) wajib diisi.',
            'started_at.required' => 'Waktu mulai wajib diisi.',
        ];
    }
}
