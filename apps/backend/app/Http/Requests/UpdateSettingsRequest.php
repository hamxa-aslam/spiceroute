<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'settings' => ['sometimes', 'array'],
            'settings.business.name' => ['sometimes', 'string', 'max:255'],
            'settings.business.currency' => ['sometimes', 'string', 'size:3'],
            'settings.business.timezone' => ['sometimes', 'string', 'timezone'],
            'document_sequences' => ['sometimes', 'array'],
            'document_sequences.*.document_type' => ['required_with:document_sequences', 'string', 'max:64'],
            'document_sequences.*.prefix' => ['sometimes', 'string', 'max:20'],
            'document_sequences.*.next_number' => ['sometimes', 'integer', 'min:1'],
            'document_sequences.*.padding' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'document_sequences.*.reset_policy' => ['sometimes', 'string', 'in:never,yearly,monthly'],
        ];
    }
}
