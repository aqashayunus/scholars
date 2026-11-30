<?php

namespace App\Rules;

use App\Support\MyKad;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A real MyKad number: 12 digits starting with a valid, past birth date (YYMMDD). */
class ValidMyKad implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! MyKad::isValid($value)) {
            $fail('This IC number is not valid: the first 6 digits must be a real date of birth (YYMMDD).');
        }
    }
}
