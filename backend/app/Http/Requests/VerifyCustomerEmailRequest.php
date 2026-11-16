<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyCustomerEmailRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => 'required|string|max:64',
            'hash' => 'required|string|size:40',
            'expires' => 'required|integer|min:1',
            'signature' => 'required|string|size:64',
        ];
    }
}
