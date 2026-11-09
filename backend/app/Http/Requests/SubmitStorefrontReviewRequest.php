<?php

namespace App\Http\Requests;

class SubmitStorefrontReviewRequest extends StorefrontCustomerRequest
{
    public function rules(): array
    {
        return [
            'product_id' => 'required|uuid',
            'rating' => 'required|integer|min:1|max:5',
            'content' => 'nullable|string|max:2000',
        ];
    }
}
