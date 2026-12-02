<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/** Same fields as a new course; the course's own Calendar code doesn't count as taken. */
class UpdateCourseRequest extends StoreCourseRequest
{
    protected function uniqueRefNo(): Unique
    {
        return Rule::unique('courses', 'ref_no')->ignore((int) $this->route('id'));
    }
}
