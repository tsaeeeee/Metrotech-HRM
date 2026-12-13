<?php

namespace App\Support;

final class EmployeeProfile
{
    public static function rules(): array
    {
        $phone = ['nullable', 'string', 'regex:/^\+?[0-9]{8,15}$/'];

        return [
            'ktp_number' => ['nullable', 'string', 'regex:/^[0-9]{16}$/'],
            'phone_number' => $phone,
            'emergency_contact' => ['nullable', 'string', 'required_with:emergency_phone', 'max:120'],
            'emergency_phone' => [...$phone, 'required_with:emergency_contact'],
            'region' => ['nullable', 'string', 'max:100'],
            'joining_year' => ['nullable', 'integer', 'between:1900,'.now('Asia/Jakarta')->year],
        ];
    }
}
