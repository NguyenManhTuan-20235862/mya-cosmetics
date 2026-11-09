<?php

namespace App\Http\Requests;

use App\Services\StorefrontSession;
use Illuminate\Foundation\Http\FormRequest;

abstract class StorefrontCustomerRequest extends FormRequest
{
    public function authorize(StorefrontSession $session): bool
    {
        $session->customer($this, true);

        return true;
    }
}
