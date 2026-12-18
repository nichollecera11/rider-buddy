<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePersonalMaintenanceEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_motorcycle_id' => [
                'required',
                'integer',
                'exists:user_motorcycles,id',
            ],
            'service_type' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'odometer_reading' => [
                'nullable',
                'integer',
                'min:0',
            ],
            'service_date' => [
                'required',
                'date',
            ],
            'cost' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:0',
            ],

            // These fields must never come from the client.
            'user_id' => ['missing'],
            'mechanic_id' => ['missing'],
            'consultation_id' => ['missing'],
            'is_verified' => ['missing'],
            'verified_at' => ['missing'],
        ];
    }
}
