<?php

namespace App\Http\Requests;

use App\Rules\VietnameseMobileNumber;

class SaveCustomerAddressRequest extends StorefrontCustomerRequest
{
    public function rules(): array
    {
        return [
            'label' => 'nullable|string|max:50',
            'receiver_name' => 'required|string|max:150',
            'receiver_phone' => ['required', 'string', new VietnameseMobileNumber],
            'province' => 'required|string|max:100',
            'district' => 'nullable|string|max:100',
            'ward' => 'required|string|max:100',
            'street' => 'required|string|max:255',
            'isDefault' => 'required|boolean',
        ];
    }

    public function attributes(): array
    {
        return [
            'label' => 'tên gợi nhớ',
            'receiver_name' => 'họ tên người nhận',
            'receiver_phone' => 'số điện thoại người nhận',
            'province' => 'tỉnh / thành phố',
            'district' => 'quận / huyện',
            'ward' => 'phường / xã',
            'street' => 'số nhà, tên đường',
            'isDefault' => 'địa chỉ mặc định',
        ];
    }
}
