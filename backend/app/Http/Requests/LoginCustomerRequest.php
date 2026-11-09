<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_if($this->user(), 409, 'Bạn đang đăng nhập. Hãy đăng xuất trước khi đổi tài khoản.');

        return true;
    }

    public function rules(): array
    {
        return [
            'email' => 'required|email|max:255',
            'password' => 'required|string|max:72',
        ];
    }
}
