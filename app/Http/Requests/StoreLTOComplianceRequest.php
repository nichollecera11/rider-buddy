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
            // Certificate of Registration (CR)
            'mv_file_number' => ['required', 'string', 'max:30', $activeUnique('mv_file_number')],
            'cr_number' => ['required', 'string', 'max:50'],
            'plate_number' => ['required', 'string', 'max:30', $activeUnique('plate_number')],
            'engine_number' => ['required', 'string', 'max:60', $activeUnique('engine_number')],
            'chassis_number' => ['required', 'string', 'max:60', $activeUnique('chassis_number')],

            // Official Receipt (OR)
            'or_number' => ['required', 'string', 'max:50'],
            'or_date' => ['required', 'date', 'before_or_equal:today'],
            'registration_expiry' => ['required', 'date', 'after:today'],
            'lto_field_office' => ['nullable', 'string', 'max:120'],

            // Separate Private Photos (CR + Latest OR)
            'cr_file' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120', 'dimensions:min_width=400,min_height=300'],
            'or_file' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120', 'dimensions:min_width=400,min_height=300'],
        ];
    }
}