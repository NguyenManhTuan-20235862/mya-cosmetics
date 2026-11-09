<?php

namespace App\Http\Requests;

use App\Rules\VietnameseMobileNumber;

class UpdateCustomerProfileRequest extends StorefrontCustomerRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:150',
            'phone' => ['nullable', 'string', new VietnameseMobileNumber],
        ];
    }
}
