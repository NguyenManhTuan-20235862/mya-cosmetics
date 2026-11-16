<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCartItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Values above shop.max_quantity_per_sku are lowered to it by StorefrontCartService; 999 only bounds bad input.
            'quantity' => 'required|integer|min:1|max:999',
        ];
    }
}
