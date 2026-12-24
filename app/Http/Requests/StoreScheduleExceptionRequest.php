<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreScheduleExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'is_day_off' => ['sometimes', 'boolean'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_if:is_day_off,false'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time', 'required_if:is_day_off,false'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
