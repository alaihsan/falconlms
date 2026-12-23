<?php

namespace App\Rules;

use App\Support\Domains;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class DomainName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || Domains::normalize($value) === null) {
            $fail(__('Enter a domain name such as lms.sekolah.sch.id.'));
        }
    }
}
