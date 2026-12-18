<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePersonalMaintenanceEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_type' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'odometer_reading' => [
                'sometimes',
                'nullable',
                'integer',
                'min:0',
            ],
            'service_date' => [
                'sometimes',
                'required',
                'date',
            ],
            'cost' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:0',
            ],

            // Ownership and motorcycle association are immutable.
            'user_id' => ['missing'],
            'user_motorcycle_id' => ['missing'],
            'mechanic_id' => ['missing'],
            'consultation_id' => ['missing'],
            'is_verified' => ['missing'],
            'verified_at' => ['missing'],
        ];
    }
}
