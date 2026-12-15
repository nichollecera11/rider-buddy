<?php

namespace App\Http\Requests;

use App\Models\Part;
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
        $existingPart = $this->route('part');
        $listingType = $this->input(
            'listing_type',
            $existingPart instanceof Part ? $existingPart->listing_type : Part::LISTING_TYPE_PART
        );

        $defaults = [];

        if ($isStore) {
            if (!$this->has('listing_type')) {
                $defaults['listing_type'] = Part::LISTING_TYPE_PART;
            }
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
                $defaults['type'] = $listingType === Part::LISTING_TYPE_MOTORCYCLE
                    ? 'original'
                    : 'aftermarket';
            }
            if (!$this->has('condition')) {
                $defaults['condition'] = 'used';
            }
        }

        if ($listingType === Part::LISTING_TYPE_MOTORCYCLE) {
            $defaults['is_universal'] = false;
            if (!$this->filled('category_id')) {
                $defaults['category_id'] = null;
            }
        }

        if (!empty($defaults)) {
            $this->merge($defaults);
        }
    }

    public function rules(): array
    {
        $existingPart = $this->route('part');
        $isUpdate = $this->isMethod('put')
            || $this->isMethod('patch')
            || ($this->isMethod('post') && $existingPart !== null);

        $listingType = $this->input(
            'listing_type',
            $existingPart instanceof Part ? $existingPart->listing_type : Part::LISTING_TYPE_PART
        );
        $isMotorcycle = $listingType === Part::LISTING_TYPE_MOTORCYCLE;

        $req = $isUpdate ? 'sometimes' : 'required';

        return [
            'listing_type' => 'sometimes|in:part,motorcycle',
            'category_id' => $isMotorcycle
                ? 'nullable|exists:categories,id'
                : "{$req}|exists:categories,id",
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

            // 2nd-hand / brand-new motorcycle specs
            'year_model' => $isMotorcycle && !$isUpdate
                ? 'required|integer|min:1970|max:2030'
                : 'nullable|integer|min:1970|max:2030',
            'odometer_km' => 'nullable|integer|min:0|max:999999',
            'engine_cc' => 'nullable|integer|min:49|max:3000',
            'transmission' => 'nullable|in:automatic,manual,semi_automatic',
            'papers_status' => 'nullable|in:complete_or_cr,open_deed,registered,for_renewal,no_papers',
            'user_motorcycle_id' => 'nullable|integer|exists:user_motorcycles,id',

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