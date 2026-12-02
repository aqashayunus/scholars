<?php

namespace App\Http\Requests\Teacher;

use App\Models\Teacher;
use App\Support\MyKad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * My Profile has two forms that post here: Personal Information (name, IC,
 * phone, address, bank) and Teaching & Curriculum (what /teachers shows).
 * Each sends only its own fields; a field that is not sent is left as it is.
 */
class UpdateTeacherProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'ic_number' => ['nullable', 'string', 'min:6', 'max:50', 'regex:/^[A-Za-z0-9\s\-]+$/', function (string $attr, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! preg_match('/^[\d\s\-]+$/', $value) || strlen(MyKad::digits($value)) !== 12) {
                    return; // a passport number is kept as typed
                }
                if (! MyKad::isValid($value)) {
                    $fail('This IC number is not valid: the first 6 digits must be a real date of birth (YYMMDD).');
                } elseif (MyKad::isTaken($value, $this->user())) {
                    $fail('This IC number is already registered to another account.');
                }
            }],
            'phone' => ['nullable', 'string', 'max:50'],
            'qualification' => ['sometimes', 'required', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'experience_years' => ['sometimes', 'required', 'integer', 'min:0', 'max:50'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'teaching_levels' => ['nullable', 'array'],
            'teaching_levels.*' => ['string', Rule::in(Teacher::TEACHING_LEVELS)],
            'teaching_levels_sent' => ['nullable', 'boolean'],
            'teaching_style' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_account_holder' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ic_number.regex' => 'IC or Passport number may only contain letters, numbers, spaces and dashes.',
            'qualification.required' => 'Please enter your highest qualification. It is shown on your public profile.',
        ];
    }
}
