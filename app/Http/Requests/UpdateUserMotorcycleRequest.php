<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUserMotorcycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userMotorcycleId = $this->route('user_motorcycle')->id;

        return [
            'brand_id' => 'sometimes|required|exists:brands,id',
            'model' => 'sometimes|required|string|max:255',
            'nickname' => 'sometimes|nullable|string|max:60',
            'year_model' => 'sometimes|nullable|digits:4',
            'plate_number' => 'sometimes|required|string|unique:user_motorcycles,plate_number,' . $userMotorcycleId,
            'engine_number' => 'sometimes|nullable|string|unique:user_motorcycles,engine_number,' . $userMotorcycleId,
            'chassis_number' => 'sometimes|nullable|string|unique:user_motorcycles,chassis_number,' . $userMotorcycleId,
            'transmission' => 'sometimes|nullable|in:manual,automatic,semi_automatic,none_electric',
            'fuel_type' => 'sometimes|nullable|in:gasoline,electric',
            'color' => 'sometimes|nullable|string|max:50',
            'last_registration_date' => 'sometimes|nullable|date',
            'insurance_expiry' => 'sometimes|nullable|date',
            'current_odometer' => 'sometimes|nullable|integer|min:0',
            'is_main' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'verification_photo' => 'sometimes|nullable|image|max:2048',
        ];
    }
}