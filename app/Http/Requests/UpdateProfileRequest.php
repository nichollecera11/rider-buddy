<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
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

        foreach (['name', 'address', 'bio'] as $field) {
            if ($this->has($field) && is_string($this->{$field})) {
                $trimmed = trim($this->{$field});
                $this->merge([$field => $trimmed === '' ? null : $trimmed]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:25', 'regex:/^(\+639|09)\d{9}$/'],
            'address' => ['sometimes', 'nullable', 'string', 'min:5', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            'remove_avatar' => ['sometimes', 'boolean'],
            'avatar' => [
                'sometimes',
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:3072',
                'dimensions:min_width=100,min_height=100,max_width=4000,max_height=4000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid Philippine mobile number (e.g., 09171234567 or +639171234567).',
            'avatar.mimes' => 'Profile photo must be a JPG, PNG, or WEBP image.',
            'avatar.max' => 'Profile photo must not exceed 3MB.',
            'avatar.dimensions' => 'Profile photo must be between 100x100 and 4000x4000 pixels.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $avatar = $this->file('avatar');
            if ($avatar && $avatar->isValid()) {
                $info = @getimagesize($avatar->getRealPath());
                if ($info === false) {
                    $validator->errors()->add('avatar', 'Uploaded profile photo is not a valid readable image.');
                }
            }
        });
    }
}