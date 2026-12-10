<?php

namespace App\Http\Requests;

use App\Models\PartOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePartOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fulfillment_type' => [
                'required',
                Rule::in([
                    PartOrder::FULFILLMENT_PICKUP,
                    PartOrder::FULFILLMENT_MECHANIC_INSTALL,
                ]),
            ],
            'user_motorcycle_id' => [
                'nullable',
                'integer',
                Rule::exists('user_motorcycles', 'id')->where(
                    fn ($query) => $query->where('user_id', $this->user()?->id)
                ),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.part_id' => ['required', 'integer', 'distinct', 'exists:parts,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }
}