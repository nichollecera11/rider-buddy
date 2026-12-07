<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLTOComplianceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $activeUnique = fn(string $column) => Rule::unique('l_t_o_compliances', $column)
            ->where(fn($q) => $q->whereIn('status', ['pending', 'approved']));

        return [
            'plate_number' => ['required', 'string', $activeUnique('plate_number')],
            'engine_number' => ['required', 'string', $activeUnique('engine_number')],
            'chassis_number' => ['required', 'string', $activeUnique('chassis_number')],
            'registration_expiry' => ['required', 'date', 'after:today'],
            'file' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
        ];
    }
}