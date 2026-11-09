<?php

namespace App\Http\Requests;

class ChangeCustomerPasswordRequest extends StorefrontCustomerRequest
{
    public function rules(): array
    {
        return [
            'current_password' => 'required|string|max:72',
            'password' => 'required|string|min:12|max:72|confirmed',
        ];
    }
}
