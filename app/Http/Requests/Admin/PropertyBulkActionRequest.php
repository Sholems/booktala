<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Bulk status changes and deletions require different property permissions.
 */
class PropertyBulkActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->input('action') === 'delete' ? 'property.delete' : 'property.edit';

        return $this->user()?->can($permission) ?? false;
    }

    public function rules(): array
    {
        return [
            'property_ids' => 'required|array',
            'property_ids.*' => 'bail|required|integer|min:1|exists:properties,id',
            'action' => 'required|string|in:active,inactive,featured,delete',
        ];
    }
}
