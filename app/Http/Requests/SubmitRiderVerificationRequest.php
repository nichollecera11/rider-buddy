<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubmitRiderVerificationRequest extends FormRequest
{
    public const GOV_ID_TYPES = [
        'drivers_license',
        'national_id',
        'umid',
        'passport',
        'postal_id',
        'prc_id',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone') && is_string($this->phone)) {
            $normalized = preg_replace('/[\s\-()]+/', '', trim($this->phone));
            $this->merge(['phone' => $normalized === '' ? null : $normalized]);
        }

        if ($this->has('address') && is_string($this->address)) {
            $trimmed = trim($this->address);
            $this->merge(['address' => $trimmed === '' ? null : $trimmed]);
        }
    }

    public function rules(): array
    {
        $imageRules = [
            'required',
            'file',
            'image',
            'mimes:jpg,jpeg,png,webp',
            'mimetypes:image/jpeg,image/png,image/webp',
            'max:5120',
            'dimensions:min_width=400,min_height=300,max_width=6000,max_height=6000',
        ];

        return [
            'gov_id_type' => ['required', 'string', Rule::in(self::GOV_ID_TYPES)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:25', 'regex:/^(\+639|09)\d{9}$/'],
            'address' => ['sometimes', 'nullable', 'string', 'min:5', 'max:255'],
            'gov_id_front' => $imageRules,
            'gov_id_back' => $imageRules,
            'selfie_with_id' => $imageRules,
        ];
    }

    public function messages(): array
    {
        return [
            'gov_id_type.in' => 'Select a valid Philippine government-issued ID.',
            'phone.regex' => 'Enter a valid Philippine mobile number (e.g., 09171234567).',
            'gov_id_front.dimensions' => 'Front ID photo is too blurry or low-resolution (minimum 400x300).',
            'gov_id_back.dimensions' => 'Back ID photo is too blurry or low-resolution (minimum 400x300).',
            'selfie_with_id.dimensions' => 'Selfie with ID is too blurry or low-resolution (minimum 400x300).',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $user = $this->user();
            $effectivePhone = $this->input('phone') ?: $user?->phone;
            $effectiveAddress = $this->input('address') ?: $user?->address;

            if (!filled($effectivePhone)) {
                $validator->errors()->add('phone', 'Please provide your mobile number before submitting ID verification.');
            }

            if (!filled($effectiveAddress)) {
                $validator->errors()->add('address', 'Please provide your address before submitting ID verification.');
            }

            $hashes = [];
            foreach (['gov_id_front', 'gov_id_back', 'selfie_with_id'] as $slot) {
                $file = $this->file($slot);
                if (!$file || !$file->isValid()) {
                    continue;
                }

                $realPath = $file->getRealPath();
                if (@getimagesize($realPath) === false) {
                    $validator->errors()->add($slot, 'Uploaded file is not a valid image.');
                    continue;
                }

                $hash = hash_file('sha256', $realPath);
                if (in_array($hash, $hashes, true)) {
                    $validator->errors()->add($slot, 'Each verification photo (Front ID, Back ID, and Selfie) must be a distinct capture.');
                } else {
                    $hashes[$slot] = $hash;
                }
            }
        });
    }
}