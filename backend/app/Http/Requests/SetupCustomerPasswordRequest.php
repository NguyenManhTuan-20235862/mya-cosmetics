<?php

namespace App\Http\Requests;

class SetupCustomerPasswordRequest extends StorefrontCustomerRequest
{
    public function rules(): array
    {
        return [
            'password' => 'required|string|min:12|max:72|confirmed',
        ];
    }
}
