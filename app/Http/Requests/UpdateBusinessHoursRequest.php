<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateBusinessHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'size:7'],
            'days.*.day_of_week' => ['required', 'integer', 'between:0,6', 'distinct'],
            'days.*.is_closed' => ['required', 'boolean'],
            'days.*.opens_at' => ['required_if:days.*.is_closed,false', 'nullable', 'date_format:H:i'],
            'days.*.closes_at' => ['required_if:days.*.is_closed,false', 'nullable', 'date_format:H:i'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ($this->input('days', []) as $index => $day) {
                if (($day['is_closed'] ?? true) === false
                    && isset($day['opens_at'], $day['closes_at'])
                    && $day['opens_at'] >= $day['closes_at']) {
                    $validator->errors()->add(
                        "days.{$index}.closes_at",
                        'closes_at deve ser maior que opens_at.',
                    );
                }
            }
        });
    }
}
