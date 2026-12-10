<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMechanicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'shop_name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'required', 'string', 'max:500'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'specialization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_number' => ['sometimes', 'required', 'string', 'min:11', 'max:30'],
            'emergency_contact' => ['sometimes', 'nullable', 'string', 'max:30'],
            'years_experience' => ['sometimes', 'required', 'integer', 'min:0', 'max:60'],
            'is_available' => ['sometimes', 'boolean'],
            'diagnostic_fee_base' => ['sometimes', 'required', 'numeric', 'min:0'],
            'service_fee_starts_at' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'latitude' => [
                'sometimes',
                'nullable',
                'required_with:longitude',
                'numeric',
                'between:-90,90',
            ],
            'longitude' => [
                'sometimes',
                'nullable',
                'required_with:latitude',
                'numeric',
                'between:-180,180',
            ],
            'is_24_7' => ['sometimes', 'boolean'],
            'offers_towing' => ['sometimes', 'boolean'],
            'offers_vulcanizing' => ['sometimes', 'boolean'],
            'offers_mobile_rescue' => ['sometimes', 'boolean'],

            'gov_id_type' => [
                'sometimes',
                'required',
                'string',
                Rule::in(StoreMechanicRequest::GOV_ID_TYPES),
            ],
            'gov_id_front' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:min_width=400,min_height=300',
            ],
            'gov_id_back' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:min_width=400,min_height=300',
            ],
            'selfie_with_id' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:min_width=400,min_height=300',
            ],
            'mechanic_certificate' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:5120',
            ],
            'image' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'shop_photo' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $latitudeProvided = $this->exists('latitude');
                $longitudeProvided = $this->exists('longitude');

                if ($latitudeProvided !== $longitudeProvided) {
                    $missingField = $latitudeProvided ? 'longitude' : 'latitude';
                    $validator->errors()->add(
                        $missingField,
                        ucfirst($missingField) . ' is required when ' . ($latitudeProvided ? 'latitude' : 'longitude') . ' is provided.'
                    );
                    return;
                }

                if ($latitudeProvided && (is_null($this->input('latitude')) !== is_null($this->input('longitude')))) {
                    $nullField = is_null($this->input('latitude')) ? 'latitude' : 'longitude';
                    $validator->errors()->add(
                        $nullField,
                        ucfirst($nullField) . ' cannot be null when the paired coordinate is provided.'
                    );
                }
            },
            function (Validator $validator) {
                $hashes = [];
                foreach (['gov_id_front', 'gov_id_back', 'selfie_with_id'] as $field) {
                    $file = $this->file($field);
                    if (!$file || !$file->isValid() || !$file->getRealPath()) {
                        continue;
                    }

                    $hash = hash_file('sha256', $file->getRealPath());
                    if (in_array($hash, $hashes, true)) {
                        $validator->errors()->add(
                            $field,
                            'Each verification slot requires a distinct live photo. Duplicate images are not allowed.'
                        );
                    }
                    $hashes[] = $hash;
                }
            },
        ];
    }
    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['is_available', 'is_24_7', 'offers_towing', 'offers_vulcanizing', 'offers_mobile_rescue'] as $flag) {
            if ($this->has($flag)) {
                $parsed = filter_var($this->input($flag), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $normalized[$flag] = $parsed;
                }
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }
}