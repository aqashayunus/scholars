<?php

namespace App\Http\Requests\Admin;

use App\Support\MyKad;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'role' => 'required|in:admin,teacher,student,parent',
            'phone' => 'nullable|string|max:30',
            'ic_number' => ['required', 'string', 'min:6', 'max:50', function (string $attr, mixed $value, \Closure $fail) {
                // 12 digits = MyKad: must be a real date and not used by anyone. Passports are kept as typed.
                if (is_string($value) && preg_match('/^\d{12}$/', MyKad::digits($value)) && preg_match('/^[\d\s\-]+$/', $value)) {
                    if (! MyKad::isValid($value)) {
                        $fail('This IC number is not valid: the first 6 digits must be a real date of birth (YYMMDD).');
                    } elseif (MyKad::isTaken($value)) {
                        $fail('This IC number is already registered to another account.');
                    }
                }
            }],
            'parent_user_id' => 'nullable|exists:users,id',
            'courses' => 'nullable|array',
            'courses.*' => 'exists:courses,id',
        ];
    }
}
