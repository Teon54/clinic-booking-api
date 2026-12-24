<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'doctor_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Doctor->value)],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            // Staff may book on behalf of a patient; patients always book for themselves.
            'patient_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', Role::Patient->value)],
            'starts_at' => ['required', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
