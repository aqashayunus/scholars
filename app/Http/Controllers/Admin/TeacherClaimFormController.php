<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Services\Admin\TeacherClaimFormService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin > Teacher Class Claims > Download claim form: the monthly claim form
 * (PDF) for one teacher, approved claims only, month by class date.
 */
class TeacherClaimFormController extends Controller
{
    public function __invoke(Request $request, TeacherClaimFormService $forms): Response
    {
        $validated = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $teacher = Teacher::with('user')->findOrFail((int) $validated['teacher_id']);
        $month = Carbon::createFromFormat('Y-m-d', $validated['month'].'-01')->startOfMonth();
        $claims = $forms->claims($teacher, $month);

        if ($claims->isEmpty()) {
            return redirect()->to(route('admin.dashboard').'#teacher-claims')
                ->with('error', 'No approved or paid claims for '.($teacher->user->name ?? 'this teacher').' in '.$month->format('F Y').'.');
        }

        return $forms->pdf($teacher, $month, $claims)->download($forms->filename($teacher, $month));
    }
}
