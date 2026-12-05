<?php

namespace App\Http\Requests\Auth;

use App\Rules\ValidPhoneNumber;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules;

class ShipperRegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Allow guests to register as shippers
    }

    /**
     * Chuẩn hoá email trước khi validate để không tạo tài khoản trùng.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);

        if (filled($this->input('phone_number'))) {
            $country = (string) ($this->input('phone_country') ?: PhoneNumber::DEFAULT_REGION);
            $e164 = PhoneNumber::combine($country, (string) $this->input('phone_number'));

            if ($e164 !== null) {
                $this->merge([
                    'phone_number' => $e164,
                    'phone_country' => $country,
                ]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Personal Information
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'phone_country' => ['nullable', 'string', 'size:2'],
            'phone_number' => [
                'required',
                'string',
                new ValidPhoneNumber,
                'unique:users',
            ],

            // Shipper Information
            'id_card_number' => ['required', 'string', 'max:20'],
            'driver_license_number' => ['required', 'string', 'max:20'],
            'vehicle_type' => ['required', 'string', 'max:255'],
            'license_plate' => ['required', 'string', 'max:20'],

            // Document Uploads
            'id_card_front' => ['required', 'image', 'mimes:jpg,png,jpeg', 'max:2048'], // 2MB max
            'id_card_back' => ['required', 'image', 'mimes:jpg,png,jpeg', 'max:2048'],
            'driver_license_front' => ['required', 'image', 'mimes:jpg,png,jpeg', 'max:2048'],
        ];
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return [
            'phone_number.regex' => 'The phone number is not valid.',
            'id_card_front.required' => 'Please upload a photo of the front of your ID card.',
            'id_card_back.required' => 'Please upload a photo of the back of your ID card.',
            'driver_license_front.required' => 'Please upload a photo of your driver\'s license.',
            '*.image' => 'The file must be an image.',
            '*.mimes' => 'Only JPG, PNG, and JPEG formats are allowed.',
            '*.max' => 'The file size must not exceed 2MB.',
        ];
    }

    /**
     * Get custom attribute names for validation errors.
     */
    public function attributes(): array
    {
        return [
            'first_name' => 'first name',
            'last_name' => 'last name',
            'phone_number' => 'phone number',
            'id_card_number' => 'ID card number',
            'driver_license_number' => 'driver\'s license number',
            'vehicle_type' => 'vehicle type',
            'license_plate' => 'license plate',
            'id_card_front' => 'ID card front photo',
            'id_card_back' => 'ID card back photo',
            'driver_license_front' => 'driver\'s license photo',
        ];
    }
}
