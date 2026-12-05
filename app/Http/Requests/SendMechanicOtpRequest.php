<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendMechanicOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contact_number' => 'required|string|min:10|max:20',
        ];
    }
}