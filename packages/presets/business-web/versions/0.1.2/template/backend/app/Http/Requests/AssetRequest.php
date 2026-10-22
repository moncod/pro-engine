<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['asset_code' => ['required', 'string', 'max:80', Rule::unique('assets')->ignore($this->route('asset'))],
            'name' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:5000'], 'acquired_on' => ['nullable', 'date']];
    }
}
