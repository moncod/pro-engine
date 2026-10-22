<?php

namespace App\Http\Requests;

use App\Models\Asset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $asset = $this->route('asset');

        return $asset instanceof Asset
            ? $this->user()?->can('update', $asset) === true
            : $this->user()?->can('create', Asset::class) === true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['asset_code' => ['required', 'string', 'max:80', Rule::unique('assets')->ignore($this->route('asset'))],
            'name' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:5000'], 'acquired_on' => ['nullable', 'date']];
    }

    /**
     * @return array{asset_code: string, name: string, description?: string|null, acquired_on?: string|null}
     */
    public function assetData(): array
    {
        /** @var array{asset_code: string, name: string, description?: string|null, acquired_on?: string|null} $data */
        $data = $this->validated();

        return $data;
    }
}
