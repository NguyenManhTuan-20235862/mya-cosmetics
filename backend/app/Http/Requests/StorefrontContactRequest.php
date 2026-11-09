<?php

namespace App\Http\Requests;

use App\Rules\VietnameseMobileNumber;
use Illuminate\Foundation\Http\FormRequest;

class StorefrontContactRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'request_key' => 'required|uuid',
            'name' => 'required|string|max:150',
            'phone' => ['nullable', 'string', new VietnameseMobileNumber],
            'email' => 'nullable|required_without:phone|email|max:255',
            'message' => 'required|string|min:10|max:5000',
        ];
    }
}
