<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\BlastEngagementEmailRequest;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreGigRequest;
use App\Http\Requests\Admin\StoreTeacherClassRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateTeacherSubjectsRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Assignment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherApplication;
use App\Models\User;
use App\Services\Admin\AssignmentQuizService;
use App\Services\Admin\ClassRequestService;
use App\Services\Admin\DashboardMetricsService;
use App\Services\Admin\GigService;
use App\Services\Admin\LearningMaterialAdminService;
use App\Services\Admin\ParentAccountService;
use App\Services\Admin\TeacherApplicationService;
use App\Services\Admin\TeacherClaimService;
use App\Services\Admin\UserManagementService;
use App\Services\PdfDiagnosticParser;
use App\Services\TeacherDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminDashboardController extends Controller
{
    public function dashboard(Request $request, DashboardMetricsService $metrics, LearningMaterialAdminService $materials)
    {
        return view('admin.dashboard', $metrics->build($request->input('diagnostic_id')) + [
            'learningMaterials' => $materials->listing(),
        ]);
    }

    // ── USER CRUD ─────────────────────────────────────────────────────────────

    public function storeUser(StoreUserRequest $request, UserManagementService $users)
    {
        $user = $users->createUser($request->validated());

        return redirect()->to(route('admin.dashboard').'#users')
            ->with('success', "User '{$user->name}' created successfully. Welcome email dispatched to {$user->email}.");
    }

    public function showUser($id, UserManagementService $users)
    {
        $user = $users->findUserForJson((int) $id);

        if (request()->wantsJson() || request()->ajax()) {
            if (! $user) {
                return response()->json(['error' => 'User not found'], 404);
            }

            return response()->json($user);
        }

        return redirect()->to(route('admin.dashboard').'#users');
    }

    public function updateUser(UpdateUserRequest $request, $id, UserManagementService $users)
    {
        // Fallback if a client/proxy sent _method=DELETE via POST/PUT to this endpoint
        if ($request->input('_method') === 'DELETE' || $request->input('action') === 'delete') {
            return $this->destroyUser($id, $users);
        }

        $user = User::findOrFail($id);
        $user = $users->updateUser($user, $request->validated());
        $message = "User '{$user->name}' updated successfully.";

        if ($request->wantsJson() || $request->ajax()) {
            // The dashboard reloads after an AJAX save, so flash it too for the toast.
            session()->flash('success', $message);

            return response()->json([
                'success' => true,
                'message' => $message,
                'user' => $user,
            ]);
        }

        return redirect()->to(route('admin.dashboard').'#users')
            ->with('success', $message);
    }

    public function destroyUser($id, UserManagementService $users)
    {
        if (auth()->id() == $id) {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['error' => 'Cannot delete your own active administrator account.'], 403);
            }

            return redirect()->to(route('admin.dashboard').'#users')
                ->with('error', 'Cannot delete your own active administrator account.');
        }

        $userName = $users->deleteUser($id);
        $message = "User '{$userName}' deleted successfully.";

        if (request()->wantsJson() || request()->ajax()) {
            // The dashboard reloads after an AJAX delete, so flash it too for the toast.
            session()->flash('success', $message);

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return redirect()->to(route('admin.dashboard').'#users')
            ->with('success', $message);
    }

    public function resetUserPassword(ResetUserPasswordRequest $request, $id, UserManagementService $users)
    {
        $user = User::findOrFail($id);
        $users->resetPassword($user, $request->validated()['password'] ?? null);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Password for '{$user->name}' has been reset. They will be asked to set a new password on next login.",
            ]);
        }

        return redirect()->to(route('admin.dashboard').'#users')
            ->with('success', "Password for '{$user->name}' has been reset. They will be asked to set a new password on next login.");
    }

    // ── TASKS & DIAGNOSTIC TESTS CRUD ─────────────────────────────────────────

    public function storeTask(Request $request, AssignmentQuizService $assignmentQuizzes)
    {
        $assignment = $assignmentQuizzes->createTask($request);
        $redirectTab = $request->input('redirect_tab', '#courses-tasks');

        if ($request->filled('student_id')) {
            return redirect()->to(route('admin.dashboard').$redirectTab)
                ->with('success', 'Personal task/notes document "'.$assignment->title.'" uploaded and assigned to student successfully.');
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Task / Diagnostic Test "'.$assignment->title.'" created and assigned to all eligible students successfully.',
                'assignment_id' => $assignment->id,
            ]);
        }

        return redirect()->to(route('admin.dashboard').$redirectTab)
            ->with('success', 'Task / Diagnostic Test "'.$assignment->title.'" created and assigned to all eligible students successfully.');
    }

    public function updateTask(Request $request, $id, AssignmentQuizService $assignmentQuizzes)
    {
        $assignment = Assignment::findOrFail($id);
        $assignment = $assignmentQuizzes->updateTask($assignment, $request);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Task "'.$assignment->title.'" updated successfully.',
                'assignment_id' => $assignment->id,
            ]);
        }

        return redirect()->to(route('admin.dashboard').'#courses-tasks')
            ->with('success', 'Task "'.$assignment->title.'" updated successfully.');
    }

    public function destroyTask($id, AssignmentQuizService $assignmentQuizzes)
    {
        $title = $assignmentQuizzes->deleteTask($id);

        return redirect()->to(route('admin.dashboard').'#courses-tasks')
            ->with('success', 'Task "'.$title.'" deleted successfully.');
    }

    /**
     * Auto-detect and parse questions, prompts, options, and page mapping from an uploaded PDF.
     */
    public function parsePdfQuestions(Request $request, PdfDiagnosticParser $pdfParser, AssignmentQuizService $assignmentQuizzes)
    {
        $result = $assignmentQuizzes->parsePdfQuestions($request, $pdfParser);
        $status = $result['status'] ?? 200;
        unset($result['status']);

        return response()->json($result, $status);
    }

    /**
     * AJAX endpoint for uploading or saving a cropped question image.
     */
    public function uploadQuestionImage(Request $request, AssignmentQuizService $assignmentQuizzes)
    {
        $result = $assignmentQuizzes->uploadQuestionImage($request);
        $status = $result['status'] ?? 200;
        unset($result['status']);

        return response()->json($result, $status);
    }

    public function gradeTask(Request $request, $assignmentId, $studentId, AssignmentQuizService $assignmentQuizzes)
    {
        $sub = $assignmentQuizzes->gradeTask($request, $assignmentId, $studentId);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Student submission graded successfully.',
                'graded_file_name' => $sub->graded_file_name,
                'graded_file_url' => $sub->graded_file_url,
            ]);
        }

        return redirect()->to(route('admin.dashboard').'#courses-tasks')
            ->with('success', 'Student submission graded successfully.');
    }

    public function getTaskSubmissions($id, AssignmentQuizService $assignmentQuizzes)
    {
        return response()->json($assignmentQuizzes->getTaskSubmissions($id));
    }

    // ── QUIZ & QUESTION CRUD ──────────────────────────────────────────────────

    public function storeQuiz(Request $request, AssignmentQuizService $assignmentQuizzes)
    {
        $quiz = $assignmentQuizzes->createQuiz($request);

        return redirect()->to(route('admin.dashboard').'#courses-quizzes')
            ->with('success', "Quiz '{$quiz->title}' created successfully.");
    }

    public function updateQuiz(Request $request, $id, AssignmentQuizService $assignmentQuizzes)
    {
        $quiz = Quiz::findOrFail($id);
        $quiz = $assignmentQuizzes->updateQuiz($quiz, $request);

        return redirect()->to(route('admin.dashboard').'#courses-quizzes')
            ->with('success', "Quiz '{$quiz->title}' updated successfully.");
    }

    public function destroyQuiz($id, AssignmentQuizService $assignmentQuizzes)
    {
        $title = $assignmentQuizzes->deleteQuiz($id);

        return redirect()->to(route('admin.dashboard').'#courses-quizzes')
            ->with('success', "Quiz '{$title}' deleted.");
    }

    public function storeQuestion(Request $request, $quizId, AssignmentQuizService $assignmentQuizzes)
    {
        $question = $assignmentQuizzes->createQuestion($quizId, $request);

        return redirect()->to(route('admin.dashboard', ['manage_quiz' => $question->quiz_id]).'#courses')
            ->with('success', "Question added to quiz '{$question->quiz->title}'.");
    }

    public function updateQuestion(Request $request, $id, AssignmentQuizService $assignmentQuizzes)
    {
        $question = Question::findOrFail($id);
        $question = $assignmentQuizzes->updateQuestion($question, $request);

        return redirect()->to(route('admin.dashboard', ['manage_quiz' => $question->quiz_id]).'#courses')
            ->with('success', 'Question updated successfully.');
    }

    public function destroyQuestion($id, AssignmentQuizService $assignmentQuizzes)
    {
        $quizId = $assignmentQuizzes->deleteQuestion($id);

        return redirect()->to(route('admin.dashboard', ['manage_quiz' => $quizId]).'#courses')
            ->with('success', 'Question deleted.');
    }

    // ── TEACHER APPLICATIONS ──────────────────────────────────────────────────

    public function approveTeacherApplication(Request $request, int $id, TeacherApplicationService $teacherApplications): RedirectResponse
    {
        $application = TeacherApplication::findOrFail($id);
        $result = $teacherApplications->approve($application, $request->input('admin_notes'));

        $message = "Teacher application for '{$application->full_name}' has been approved and their educator account is now active.";

        if (! $result['newAccount']) {
            return redirect()->to(route('admin.dashboard').'#teachers-applications')->with('success', $message." {$application->email} already had an account, so it keeps its existing password (no temporary password was emailed).");
        }

        if (! $result['welcomeEmailSent']) {
            return redirect()->to(route('admin.dashboard').'#teachers-applications')->with('success', $message)
                ->with('error', "The welcome email with the temporary password could not be sent to {$application->email}. Set one with 'Quick Reset Password' in User Management, or ask them to use 'Forgot password?' on the login page.");
        }

        return redirect()->to(route('admin.dashboard').'#teachers-applications')->with('success', $message.' A temporary password has been emailed to them.');
    }

    public function rejectTeacherApplication(Request $request, $id, TeacherApplicationService $teacherApplications)
    {
        $application = TeacherApplication::findOrFail($id);
        $teacherApplications->reject($application, $request->input('admin_notes'));

        return redirect()->to(route('admin.dashboard').'#teachers-applications')->with('success', "Teacher application for '{$application->full_name}' has been marked as rejected.");
    }

    /**
     * Serve an applicant's uploaded document to an admin, inline. Routed
     * through here (not a public /storage URL) so only admins can open it.
     */
    public function viewTeacherApplicationDocument(int $id, string $type, TeacherDocumentService $documents): BinaryFileResponse|Response
    {
        $application = TeacherApplication::findOrFail($id);
        $type = $documents->normalizeType($type) ?? abort(404, 'Invalid document type requested.');

        $stored = $application->{$documents->column($type)}
            ?: abort(404, 'No '.str_replace('_', ' ', $type).' has been uploaded for this application.');

        $resolved = $documents->resolvePath($stored);
        if (! $resolved) {
            return response()->view('errors.document-not-found', [
                'documentType' => $documents->label($type),
                'applicantName' => $application->full_name,
                'fileName' => basename($stored),
            ], 404);
        }

        return response()->file($resolved, $documents->inlineHeaders($resolved));
    }

    // ── TEACHING GIGS ─────────────────────────────────────────────────────────

    public function storeGig(StoreGigRequest $request, GigService $gigs)
    {
        $gig = $gigs->publish($request->validated());

        return redirect()->to(route('admin.dashboard').'#records')
            ->with('success', "Teaching Gig '{$gig->title}' published with payout ".Setting::get('currency_symbol', 'RM').' '.number_format($gig->payout_amount, 2).'.');
    }

    public function destroyGig($id, GigService $gigs)
    {
        $title = $gigs->remove($id);

        return redirect()->to(route('admin.dashboard').'#records')
            ->with('success', "Teaching Gig '{$title}' removed.");
    }

    // ── TEACHER SUBJECT & CLASS MANAGEMENT ────────────────────────────────────

    public function updateTeacherSubjects(UpdateTeacherSubjectsRequest $request, $id, TeacherApplicationService $teacherApplications)
    {
        $teacher = Teacher::findOrFail($id);
        $teacherApplications->updateSubjects($teacher, $request->input('subject_ids', []));
        $name = $teacher->user->name ?? 'Teacher #'.$id;

        return redirect()->to(route('admin.dashboard').'#teachers')
            ->with('success', "Subject assignments updated for {$name}.");
    }

    public function storeTeacherClass(StoreTeacherClassRequest $request, $id, TeacherApplicationService $teacherApplications)
    {
        $teacher = Teacher::findOrFail($id);
        $course = $teacherApplications->createClass($teacher, $request->validated());
        $name = $teacher->user->name ?? 'Teacher #'.$id;

        return redirect()->to(route('admin.dashboard').'#teachers')
            ->with('success', "Class '{$course->title}' created and assigned to {$name}.");
    }

    public function toggleStudentStatus($id, UserManagementService $users)
    {
        [$name, $label] = $users->toggleStudentStatus($id);

        return redirect()->to(route('admin.dashboard').'#student')
            ->with('success', "Student '{$name}' status updated to {$label}.");
    }

    public function toggleTeacherStatus($id, UserManagementService $users)
    {
        [$name, $label] = $users->toggleTeacherStatus($id);

        return redirect()->to(route('admin.dashboard').'#teachers')
            ->with('success', "Teacher '{$name}' status updated to {$label} (Company record preserved).");
    }

    // ── PARENT ACCOUNTS DIRECTORY ──────────────────────────────────────────────

    public function linkParentStudent(Request $request, ParentAccountService $parentAccounts)
    {
        $validated = $request->validate([
            'parent_user_id' => 'required|exists:users,id',
            'student_id' => 'required|exists:students,id',
            'relationship' => 'nullable|string|max:50',
            'is_primary' => 'nullable|boolean',
        ]);

        try {
            ['parent' => $parent, 'student' => $student] = $parentAccounts->linkParentStudent(
                $validated,
                $request->boolean('is_primary', false)
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->to(route('admin.dashboard').'#parent-accounts')
            ->with('success', "Successfully linked parent '{$parent->name}' with student '{$student->user->name}'.");
    }

    public function unlinkParentStudent(Request $request, ParentAccountService $parentAccounts)
    {
        $validated = $request->validate([
            'parent_user_id' => 'required|exists:users,id',
            'student_id' => 'required|exists:students,id',
        ]);

        $parentAccounts->unlinkParentStudent($validated);

        return redirect()->to(route('admin.dashboard').'#parent-accounts')
            ->with('success', 'Parent and child link removed successfully.');
    }

    // ── TEACHER CLASS FEE CLAIMS ────────────────────────────────────────────────

    public function approveTeacherClaim($id, TeacherClaimService $claims)
    {
        $claim = $claims->approve($id);

        return redirect()->to(route('admin.dashboard').'#teacher-claims')
            ->with('success', "Class fee claim '{$claim->claim_number}' approved successfully.");
    }

    public function rejectTeacherClaim(Request $request, $id, TeacherClaimService $claims)
    {
        $claim = $claims->reject($id, $request->input('admin_notes'));

        return redirect()->to(route('admin.dashboard').'#teacher-claims')
            ->with('success', "Class fee claim '{$claim->claim_number}' marked as rejected.");
    }

    public function markPaidTeacherClaim(Request $request, $id, TeacherClaimService $claims)
    {
        $validated = $request->validate([
            'payment_method' => 'nullable|string|max:100',
            'payment_reference' => 'nullable|string|max:255',
            'paid_at' => 'nullable|date',
            'payment_proof' => 'required|file|max:10240|mimes:jpg,jpeg,png,pdf',
        ], [
            'payment_proof.required' => 'Please attach the payment proof before recording this payout.',
            'payment_proof.uploaded' => 'The payment proof could not be uploaded. Please use a file of up to 10 MB.',
            'payment_proof.max' => 'The payment proof must be 10 MB or smaller.',
            'payment_proof.mimes' => 'The payment proof must be a JPG, PNG or PDF file.',
        ]);

        $claim = $claims->markPaid((int) $id, $validated, $request->file('payment_proof'));

        return redirect()->to(route('admin.dashboard').'#teacher-claims')
            ->with('success', "Class fee claim '{$claim->claim_number}' marked as paid.");
    }

    // ── TEACHER CLASS REQUESTS (reschedule & cancellation approvals) ─────────

    public function approveClassRequest(Request $request, int $id, ClassRequestService $classRequests): RedirectResponse|JsonResponse
    {
        $classRequest = $classRequests->approve($id, $request->input('admin_note'), (int) $request->user()->id);
        $message = "Class {$classRequest->type} request for '{$classRequest->liveClass?->title}' approved successfully.";

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->to(route('admin.dashboard').'#class-requests')->with('success', $message);
    }

    public function rejectClassRequest(Request $request, int $id, ClassRequestService $classRequests): RedirectResponse|JsonResponse
    {
        $classRequest = $classRequests->reject($id, $request->input('admin_note'));
        $message = "Class {$classRequest->type} request for '{$classRequest->liveClass?->title}' rejected.";

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->to(route('admin.dashboard').'#class-requests')->with('success', $message);
    }

    // ── OUTREACH & ENGAGEMENT HUB ─────────────────────────────────────────────

    /**
     * Toggle a user's is_active flag (admin account deactivation / reactivation).
     * Also syncs associated student.status or teacher.application_status.
     */
    public function toggleUserIsActive($id, UserManagementService $users)
    {
        $result = $users->toggleUserIsActive($id);

        if ($result === null) {
            return redirect()->back()->with('error', 'You cannot deactivate your own account.');
        }

        [$name, $label] = $result;

        return redirect()->to(route('admin.dashboard').'#records')
            ->with('success', "User '{$name}' has been {$label}.");
    }

    /**
     * Send a personalised engagement blast email to selected non-active users.
     */
    public function blastEngagementEmail(BlastEngagementEmailRequest $request, UserManagementService $users)
    {
        [$sent, $failed] = $users->sendEngagementBlast($request->validated());

        $msg = "Engagement email sent to {$sent} recipient(s).";
        if ($failed > 0) {
            $msg .= " ({$failed} failed — check mail configuration.)";
        }

        return redirect()->to(route('admin.dashboard').'#records')->with('success', $msg);
    }

    /**
     * Export non-active users as a CSV file for external outreach/CRM tools.
     */
    public function exportInactiveUsersCsv(UserManagementService $users): StreamedResponse
    {
        return $users->exportInactiveUsersCsv();
    }
}
