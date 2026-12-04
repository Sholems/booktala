<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validation for PropertyController::update(). Access is checked by the route middleware.
 */
class PropertyUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($code = $this->input('unit_code'))) {
            $this->merge(['unit_code' => Str::upper($code)]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => 'required',
            'unit_code' => ['bail', 'nullable', 'string', 'max:40', 'regex:/\A[A-Z0-9][A-Z0-9-]*\z/', Rule::unique('properties')->ignore($this->route('property'))],
            'slug' => 'required',
            'description' => 'required',
            'address' => 'required',
            'city' => 'required',
            'state' => 'required',
            'price_per_night' => 'required|numeric',
            'price_per_week' => 'nullable|numeric',
            'price_per_month' => 'nullable|numeric',
            'max_guests' => 'required|integer',
            'bedrooms' => 'required|integer',
            'bathrooms' => 'required|integer',
            'toilets' => 'required|integer',
            'min_nights' => 'nullable|integer|min:1',
            'max_nights' => 'nullable|integer|min:1',
            'status' => 'required|in:active,inactive,maintenance',
            'is_featured' => 'required|boolean',
            'short_description' => 'nullable|string',
            'meta_title' => 'nullable|string|max:70',
            'meta_description' => 'nullable|string|max:160',
            'house_rules' => 'nullable|string',
            'cancellation_policy' => 'nullable|string',
            // Blank owner = the company; blank site = its own one-unit site (see Property::booted).
            'owner_id' => 'nullable|exists:owners,id',
            'site_id' => 'nullable|exists:sites,id',
        ];
    }
}
