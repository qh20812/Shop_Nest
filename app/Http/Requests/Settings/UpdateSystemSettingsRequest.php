<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSystemSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:100'],

            'vietqr' => ['required', 'array'],
            'vietqr.bank_bin' => ['nullable', 'string', 'max:20'],
            'vietqr.bank_name' => ['nullable', 'string', 'max:120'],
            'vietqr.account_no' => ['nullable', 'string', 'max:40'],
            'vietqr.account_name' => ['nullable', 'string', 'max:120'],

            'topup' => ['required', 'array'],
            'topup.min_amount' => ['required', 'numeric', 'min:0'],
            'topup.max_amount' => ['required', 'numeric', 'gte:topup.min_amount'],

            'withdrawal' => ['required', 'array'],
            'withdrawal.min_amount' => ['required', 'numeric', 'min:0'],
            'withdrawal.max_amount' => ['required', 'numeric', 'gte:withdrawal.min_amount'],

            'contact' => ['required', 'array'],
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.phone' => ['nullable', 'string', 'max:30'],
            'contact.address' => ['nullable', 'string', 'max:255'],

            'providers' => ['required', 'array'],
            'providers.*' => ['array'],
            'providers.*.enabled' => ['boolean'],
            'providers.*.tracking_url' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * At least one carrier must stay available for handover forms.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $providers = $this->input('providers', []);
            $enabled = collect($providers)->contains(
                fn ($provider) => is_array($provider) && (bool) ($provider['enabled'] ?? false),
            );

            if (! $enabled) {
                $validator->errors()->add('providers', 'Giữ ít nhất một đơn vị vận chuyển đang bật.');
            }
        });
    }
}
