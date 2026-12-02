<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** "OS-012", "os 12" or "12" all mean Calendar code number 12. */
    protected function prepareForValidation(): void
    {
        if ($this->has('ref_no')) {
            $this->merge(['ref_no' => self::refNoFromInput($this->input('ref_no'))]);
        }
    }

    public static function refNoFromInput(mixed $value): mixed
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return preg_match('/^(?:OS[\s-]*)?0*(\d+)$/i', $value, $m) ? (int) $m[1] : $value;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'subject_id' => 'required|exists:subjects,id',
            'teacher_id' => 'nullable|exists:teachers,id',
            'level' => 'required|string|max:50',
            'status' => 'required|in:published,draft,archived',
            'total_lessons' => 'nullable|integer|min:1',
            'description' => 'nullable|string',
            'ref_no' => ['nullable', 'integer', 'min:1', 'max:99999', $this->uniqueRefNo()],
        ];
    }

    protected function uniqueRefNo(): Unique
    {
        return Rule::unique('courses', 'ref_no');
    }

    public function messages(): array
    {
        $code = is_int($this->input('ref_no')) ? sprintf('OS-%03d', $this->input('ref_no')) : 'This code';

        return [
            'ref_no.unique' => "Calendar code {$code} is already used by another course.",
            'ref_no.integer' => 'The Calendar code must be a number, like 12 or OS-012.',
            'ref_no.min' => 'The Calendar code must be a number, like 12 or OS-012.',
            'ref_no.max' => 'The Calendar code must be a number, like 12 or OS-012.',
        ];
    }
}
