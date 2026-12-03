<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMechanicAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Middleware + Policy handle verification and ownership
    }

    public function rules(): array
    {
        return [
            'is_available' => ['sometimes', 'boolean'],
            'latitude' => ['sometimes', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ];
    }
}