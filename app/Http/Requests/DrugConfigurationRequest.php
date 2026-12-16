<?php

namespace App\Http\Requests;

use App\Models\Drug;
use App\Services\DrugService\DrugConfigurationService;
use Illuminate\Foundation\Http\FormRequest;

class DrugConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $adminRef = $user ? $user->reference()->first() : null;
        $role = strtolower(trim((string) ($adminRef?->role ?? '')));

        return $role === 'administrator';
    }

    protected function prepareForValidation(): void
    {
        $payload = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $payload['name'] = trim($this->input('name'));
        }

        if ($this->has('code') && is_string($this->input('code'))) {
            $payload['code'] = Drug::normalizeCode($this->input('code'));
        }

        $hasCutOff = $this->exists('cut_off') || $this->exists('cutOff');
        if ($hasCutOff) {
            $rawCutOff = $this->exists('cut_off') ? $this->input('cut_off') : $this->input('cutOff');
            if ($rawCutOff === null || (is_string($rawCutOff) && trim($rawCutOff) === '')) {
                $payload['cut_off'] = null;
            } elseif (is_string($rawCutOff)) {
                $trimmed = trim($rawCutOff);
                $payload['cut_off'] = preg_match('/^-?\d+$/', $trimmed) === 1
                    ? (int) $trimmed
                    : $trimmed;
            } else {
                $payload['cut_off'] = $rawCutOff;
            }
        }

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $routeDrug = $this->route('drug');
        $ignoreId = $routeDrug instanceof Drug
            ? (int) $routeDrug->id
            : (is_numeric($routeDrug) ? (int) $routeDrug : null);

        $service = app(DrugConfigurationService::class);

        return [
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'code' => [
                'required',
                'string',
                'min:1',
                'max:50',
                static function (string $attribute, mixed $value, \Closure $fail) use ($service, $ignoreId): void {
                    if (!is_string($value)) {
                        return;
                    }

                    if (!$service->isCodeAvailable($value, $ignoreId)) {
                        $fail('The drug code has already been taken.');
                    }
                },
            ],
            'cut_off' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Drug Name is required.',
            'code.required' => 'Drug Code is required.',
            'cut_off.integer' => 'Cut-Off must be a valid whole number (ng/mL).',
            'cut_off.min' => 'Cut-Off must be a non-negative integer.',
        ];
    }
}
