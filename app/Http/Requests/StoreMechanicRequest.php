<?php

namespace App\Http\Requests;

use App\Services\MechanicPhoneOtpService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMechanicRequest extends FormRequest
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
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'shop_name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['required', 'string', 'max:30'],
            'phone_verification_token' => ['required', 'string'],
            'emergency_contact' => ['nullable', 'string', 'max:30'],
            'years_experience' => ['required', 'integer', 'min:0', 'max:60'],
            'diagnostic_fee_base' => ['required', 'numeric', 'min:0'],
            'service_fee_starts_at' => ['nullable', 'numeric', 'min:0'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_24_7' => ['sometimes', 'boolean'],
            'offers_towing' => ['sometimes', 'boolean'],
            'offers_vulcanizing' => ['sometimes', 'boolean'],
            'offers_mobile_rescue' => ['sometimes', 'boolean'],
            'gov_id_type' => [
                'required',
                'string',
                Rule::in(self::GOV_ID_TYPES),
            ],
            'gov_id_front' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:min_width=400,min_height=300',
            ],
            'gov_id_back' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:min_width=400,min_height=300',
            ],
            'selfie_with_id' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:min_width=400,min_height=300',
            ],
            'mechanic_certificate' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:5120',
            ],
            'image' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'shop_photo' => [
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
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['contact_number', 'phone_verification_token'])) {
                    return;
                }

                $user = $this->user();
                if (!$user) {
                    return;
                }

                $otpService = app(MechanicPhoneOtpService::class);
                $verifiedAt = $otpService->getVerifiedTimestamp(
                    $user->id,
                    (string) $this->input('contact_number'),
                    $this->input('phone_verification_token')
                );

                if (!$verifiedAt) {
                    $validator->errors()->add(
                        'phone_verification_token',
                        'Phone number has not been verified via OTP or the verification session expired.'
                    );
                }
            },
        ];
    }
    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['is_24_7', 'offers_towing', 'offers_vulcanizing', 'offers_mobile_rescue'] as $flag) {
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