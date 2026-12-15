<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ScanLtoDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type' => ['required', 'in:cr,or'],
            'file' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:6144'],
        ];
    }
}