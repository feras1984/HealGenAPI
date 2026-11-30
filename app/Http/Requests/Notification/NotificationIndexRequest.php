<?php

namespace App\Http\Requests\Notification;

use App\Enums\NotificationPriorityEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NotificationIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) (
            $user
            && $user->is_active
            && $user->hasAdminRole(['administrator', 'expert', 'inspector', 'employee'])
        );
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxPerPage = (int) config('notifications.max_per_page', 100);

        return [
            'status' => ['nullable', 'string', Rule::in(['all', 'unread'])],
            'category' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_\-]+$/i'],
            'priority' => ['nullable', 'string', Rule::in(NotificationPriorityEnum::values())],
            'per_page' => ['nullable', 'integer', 'min:1', "max:{$maxPerPage}"],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxPerPage = (int) config('notifications.max_per_page', 100);

        return [
            'status.in' => 'The selected status must be either "all" or "unread".',
            'priority.in' => 'The selected priority is invalid. Allowed: ' . implode(', ', NotificationPriorityEnum::values()) . '.',
            'category.regex' => 'The category format is invalid. Allowed characters: lowercase alphanumeric, hyphens, and underscores.',
            'per_page.max' => "The per_page value may not be greater than {$maxPerPage}.",
            'per_page.min' => 'The per_page value must be at least 1.',
        ];
    }
}
