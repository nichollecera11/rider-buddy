<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $isStore = $this->isMethod('post') && !$this->route('part');

        if ($isStore) {
            $defaults = [];
            if (!$this->has('is_negotiable')) {
                $defaults['is_negotiable'] = false;
            }
            if (!$this->has('is_universal')) {
                $defaults['is_universal'] = false;
            }
            if (!$this->has('is_open_for_swap')) {
                $defaults['is_open_for_swap'] = false;
            }
            if (!$this->has('stock_quantity')) {
                $defaults['stock_quantity'] = 1;
            }
            if (!$this->has('type')) {
                $defaults['type'] = 'aftermarket';
            }
            if (!$this->has('condition')) {
                $defaults['condition'] = 'used';
            }

            if (!empty($defaults)) {
                $this->merge($defaults);
            }
        }
    }

    public function rules(): array
    {
        $isUpdate = $this->isMethod('put')
            || $this->isMethod('patch')
            || ($this->isMethod('post') && $this->route('part') !== null);

        $req = $isUpdate ? 'sometimes' : 'required';

        return [
            'category_id' => "{$req}|exists:categories,id",
            'brand_id' => "{$req}|exists:brands,id",
            'part_name' => "{$req}|string|max:255",
            'part_number' => 'nullable|string|max:120',
            'type' => "{$req}|in:original,replacement,aftermarket",
            'condition' => "{$req}|in:new,used",
            'price' => "{$req}|numeric|min:0",
            'is_negotiable' => "{$req}|boolean",
            'stock_quantity' => "{$req}|integer|min:0",
            'oem_compatibility' => 'nullable|string|max:500',
            'is_universal' => "{$req}|boolean",
            'dimensions' => 'nullable|string|max:255',
            'is_open_for_swap' => "{$req}|boolean",
            'swap_preferences' => 'required_if:is_open_for_swap,true,1|nullable|string|max:500',
            'description' => 'nullable|string|max:3000',
            'location' => 'nullable|string|max:255',
            'status' => 'sometimes|in:available,sold',

            // Multi-image support on create & update (up to 5 photos)
            'images' => 'nullable|array|max:5',
            'images.*' => 'image|mimes:jpeg,png,jpg,webp|max:4096',

            'new_images' => 'nullable|array|max:5',
            'new_images.*' => 'image|mimes:jpeg,png,jpg,webp|max:4096',
            'remove_image_ids' => 'nullable|array',
            'remove_image_ids.*' => 'integer|exists:images,id',
            'primary_image_id' => 'nullable|integer|exists:images,id',
        ];
    }
}