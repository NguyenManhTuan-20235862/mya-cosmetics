<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class VietnameseMobileNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/D', $value)) {
            $fail('validation.regex')->translate();
        }
    }
}
