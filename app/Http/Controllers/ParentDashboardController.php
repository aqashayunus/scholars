<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\StudentAssignmentStatus;
use App\Http\Requests\Parent\ConnectChildRequest;
use App\Http\Requests\Parent\CreateCustomInvoiceRequest;
use App\Http\Requests\Parent\PayChildInvoiceRequest;
use App\Http\Requests\Parent\StoreChildRequest;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\StudentAssignment;
use App\Models\StudentAttendance;
use App\Models\UserNotification;
use App\Services\Parent\AcademicProgressService;
use App\Services\Parent\BillingService;
use App\Services\Parent\ChildAccessService;
use App\Services\ParentLinkService;
use App\Services\Student\AssignmentService;
use App\Services\Student\ClassScheduleService;
use App\Services\StudentAccessRestrictionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ParentDashboardController extends Controller
{
    public function __construct(
        private StudentAccessRestrictionService $restrictionService,
        private ParentLinkService $parentLinkService,
        private ChildAccessService $access,
        private AcademicProgressService $academic,
        private BillingService $billing,
    ) {}

    // ─────────────────────────────────────────────────────────────────────────
    // PAGES
    // ─────────────────────────────────────────────────────────────────────────

    public function dashboard(Request $request)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, $request->query('child_id'));

        $isChildRestricted = $child ? $this->restrictionService->isStudentRestricted($child) : false;
        $restrictionDetails = $isChildRestricted ? $this->restrictionService->getRestrictionDetails($child) : null;

        if ($isChildRestricted) {
            $childProgress = [];
            $attStats = ['total' => 0, 'attended' => 0, 'absent' => 0, 'late' => 0, 'pct' => 0];
            $overallProgress = 0;
            $needsAttention = [];
            $upcomingClasses = collect();
            $nextClass = null;
            $pendingTasks = null;
        } else {
            $childProgress = $child ? $this->academic->getChildProgress($child) : [];
            $attStats = $child ? $this->academic->getAttendanceStats($child) : ['total' => 0, 'attended' => 0, 'absent' => 0, 'late' => 0, 'pct' => 0];
            $overallProgress = count($childProgress) > 0
                ? (int) round(collect($childProgress)->avg('pct'))
                : 0;
            $needsAttention = $this->academic->needsAttention($childProgress);
            $upcomingClasses = $child ? $this->academic->getUpcomingClasses($child, 3) : collect();
            $nextClass = $upcomingClasses->first();
            // Same rule as the Attendance page and the student's Tasks page.
            $pendingTasks = $child ? $this->pendingTaskCount($child) : null;
        }

        // Financial metric cards data
        $payments = $this->billing->dashboardPayments($user, $children, $child);

        $summary = $this->billing->outstandingSummary($payments, $children, $child);
        $totalOutstanding = $summary['totalOutstanding'];
        $pendingCount = $summary['pendingCount'];
        $outstanding = $totalOutstanding;
        $lastPaymentMade = $summary['lastPaymentMade'];
        $nextPaymentDue = $summary['nextPaymentDue'];
        $latestPayment = $lastPaymentMade;

        return view('parent.dashboard', compact(
            'children', 'child', 'childProgress', 'attStats', 'overallProgress',
            'needsAttention', 'upcomingClasses', 'nextClass',
            'latestPayment', 'outstanding', 'totalOutstanding', 'pendingCount',
            'lastPaymentMade', 'nextPaymentDue', 'isChildRestricted', 'restrictionDetails', 'pendingTasks'
        ));
    }

    public function progress(Request $request)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, $request->query('child_id'));

        if ($child && $this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        $childProgress = $child ? $this->academic->getChildProgress($child) : [];
        $overallProgress = count($childProgress) > 0
            ? (int) round(collect($childProgress)->avg('pct'))
            : 0;
        $needsAttention = $this->academic->needsAttention($childProgress);

        return view('parent.progress', compact(
            'children', 'child', 'childProgress', 'overallProgress', 'needsAttention'
        ));
    }

    public function classes(Request $request)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, $request->query('child_id'));

        if ($child && $this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        $upcomingClasses = $child ? $this->academic->getUpcomingClasses($child, 10) : collect();
        $nextClass = $upcomingClasses->first();
        $pastClasses = $child ? $this->academic->getPastClasses($child, 10) : collect();
        $attStats = $child ? $this->academic->getAttendanceStats($child) : ['total' => 0, 'attended' => 0, 'absent' => 0, 'late' => 0, 'pct' => 0];

        $classesThisWeek = $child
            ? ClassScheduleService::getStudentLiveClassesQuery($child)
                ->whereBetween('scheduled_at', [now()->startOfWeek(), now()->endOfWeek()])
                ->count()
            : 0;

        $attendanceLog = $child
            ? StudentAttendance::where('student_id', $child->id)
                ->with('liveClass.course.subject')
                ->whereHas('liveClass', fn ($q) => $q->whereBetween('scheduled_at', [now()->startOfMonth(), now()->endOfMonth()])
                )
                ->orderByDesc('created_at')
                ->get()
            : collect();

        return view('parent.classes', compact(
            'children', 'child',
            'upcomingClasses', 'nextClass', 'pastClasses',
            'attStats', 'classesThisWeek', 'attendanceLog'
        ));
    }

    public function attendance(Request $request)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user, ['attendances.liveClass']);
        $child = $this->access->getAuthorizedChild($children, $request->query('child_id'));

        if ($child && $this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        $attStats = $child ? $this->academic->getAttendanceStats($child) : ['total' => 0, 'attended' => 0, 'absent' => 0, 'late' => 0, 'pct' => 0];

        $attendanceLog = $child
            ? StudentAttendance::where('student_id', $child->id)
                ->with('liveClass.course.subject')
                ->orderByDesc('created_at')
                ->take(20)
                ->get()
            : collect();

        $childrenStats = $children->map(function (Student $c) {
            $att = $this->academic->getAttendanceStats($c);
            $pgs = $c->enrollments->avg('progress_pct') ?? 0;
            // Same rule as the student's Tasks page: only tasks that still exist.
            $pendingTasks = $this->pendingTaskCount($c);

            return [
                'student' => $c,
                'attPct' => $att['pct'],
                'progressPct' => (int) round($pgs),
                'pendingTasks' => $pendingTasks,
            ];
        });

        return view('parent.attendance', compact(
            'children', 'child', 'childrenStats', 'attStats', 'attendanceLog'
        ));
    }

    /** Tasks the child still has to hand in (only tasks that still exist). */
    private function pendingTaskCount(Student $student): int
    {
        return $student->assignments()->whereHas('assignment')
            ->where('status', StudentAssignmentStatus::Pending)->count();
    }

    /** The bell's "Mark all as read". */
    public function readAllNotifications(): JsonResponse
    {
        UserNotification::where('user_id', auth()->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CHILD-SPECIFIC PROTECTED ACADEMIC ROUTES (RESTful)
    // ─────────────────────────────────────────────────────────────────────────

    public function childProgress(Request $request, $childId)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, (string) $childId);

        if ($this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        $request->merge(['child_id' => $child->id]);

        return $this->progress($request);
    }

    public function childResults(Request $request, $childId)
    {
        return $this->childProgress($request, $childId);
    }

    public function childAttendance(Request $request, $childId)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, (string) $childId);

        if ($this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        $request->merge(['child_id' => $child->id]);

        return $this->attendance($request);
    }

    public function childClasses(Request $request, $childId)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, (string) $childId);

        if ($this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        $request->merge(['child_id' => $child->id]);

        return $this->classes($request);
    }

    public function childAssignments(Request $request, $childId)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, (string) $childId);

        if ($this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        return redirect()->route('parent.tasks', ['child_id' => $child->id]);
    }

    /**
     * The child's tasks, read-only: to do (overdue / catch-up flagged),
     * waiting for the teacher, and graded with score, feedback and the
     * graded file. Built from the student's own Tasks data, so both sides
     * always show the same tasks and counts.
     */
    public function tasks(Request $request, AssignmentService $assignmentService): View|Response
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, $request->query('child_id'));

        if ($child && $this->restrictionService->isStudentRestricted($child)) {
            $details = $this->restrictionService->getRestrictionDetails($child);

            return response()->view('parent.child-restricted', compact('children', 'child', 'details'), 403);
        }

        $data = $child ? $assignmentService->tasksData($child) : ['assignments' => collect()];
        $assignments = $data['assignments'];

        $toDo = $assignments->filter(fn (StudentAssignment $sa) => $sa->status === StudentAssignmentStatus::Pending)
            ->sortBy(fn (StudentAssignment $sa) => [
                $sa->is_catch_up ? 1 : 0,
                $sa->assignment?->dueAt()->timestamp ?? PHP_INT_MAX,
            ])->values();
        $waiting = $assignments->filter(fn (StudentAssignment $sa) => in_array($sa->status, [
            StudentAssignmentStatus::Submitted, StudentAssignmentStatus::Late, StudentAssignmentStatus::PendingReview,
        ], true))->values();
        $graded = $assignments->filter(fn (StudentAssignment $sa) => $sa->status === StudentAssignmentStatus::Graded)->values();

        $overdueCount = $data['overdueCount'] ?? 0;

        return view('parent.tasks', compact('children', 'child', 'toDo', 'waiting', 'graded', 'overdueCount'));
    }

    public function storeChild(StoreChildRequest $request)
    {
        $parent = auth()->user();
        $result = $this->access->createChild($parent, $request->validated());

        return match ($result['status']) {
            'duplicate_ic' => redirect()->back()
                ->withInput()
                ->withErrors(['child_ic_number' => 'A student account with this IC number already exists. Please use "Connect Existing Student" to link them.']),
            'error' => redirect()->back()->withErrors(['name' => 'Failed to create child account. Please try again.']),
            default => redirect()->route('parent.dashboard', ['child_id' => $result['student']->id])->with('success',
                "✓ Child account for {$result['student']->user->name} created and linked successfully!"
            ),
        };
    }

    /**
     * Connect an existing student to this parent using the student's MyKad IC number or email.
     */
    public function connectChild(ConnectChildRequest $request)
    {
        $parent = auth()->user();
        $identifier = trim($request->input('identifier'));
        $relationship = $request->input('relationship', 'Guardian');

        $result = $this->access->connectChild($parent, $this->parentLinkService, $identifier, $relationship);

        return match ($result['status']) {
            'not_found' => redirect()->back()
                ->withInput()
                ->withErrors(['identifier' => 'No student found with that IC number or email. Please check and try again.']),
            'already_linked' => redirect()->back()
                ->with('success', "{$result['student']->user->name} is already linked to your account."),
            'active' => redirect()->route('parent.dashboard', ['child_id' => $result['student']->id])
                ->with('success', "✓ Successfully linked {$result['student']->user->name} to your parent account!"),
            'pending' => redirect()->back()
                ->with('success', 'This student already has a guardian on file. A request has been sent to the existing guardian for approval — you will gain access once they approve it.'),
        };
    }

    /**
     * Display parent payments, invoices, billing overview and receipts.
     */
    public function payments(Request $request)
    {
        $user = auth()->user();
        $children = $this->access->getParentChildren($user);
        $child = $this->access->getAuthorizedChild($children, $request->query('child_id'));

        return view('parent.payments', array_merge(
            ['children' => $children, 'child' => $child],
            $this->billing->paymentsPageData($user, $children, $child)
        ));
    }

    /**
     * Process child invoice payment by parent.
     */
    public function payChildInvoice(PayChildInvoiceRequest $request, $id)
    {
        $parent = auth()->user();
        $children = $this->access->getParentChildren($parent);
        $childIds = $children->pluck('id')->toArray();

        // Short-circuit before touching the payment flow, same order as
        // before extraction — an already-paid invoice must not go through
        // the bank-transfer proof_file requirement (the FormRequest itself
        // skips that rule entirely once it sees the invoice is Paid).
        $invoice = Invoice::whereIn('student_id', $childIds)->findOrFail($id);
        if ($invoice->status === InvoiceStatus::Paid) {
            return back()->with('info', 'This invoice has already been fully paid.');
        }

        $paymentMethod = $request->input('payment_method', 'fpx');
        $proofFile = $paymentMethod === 'bank_transfer' ? $request->file('proof_file') : null;

        $result = $this->billing->payInvoice($parent, $childIds, (int) $id, $paymentMethod, $proofFile);

        return match ($result['status']) {
            'redirect_away' => redirect()->away($result['url']),
            'gateway_error' => back()->with('error', $result['message']),
            default => back()->with('success', $result['message']),
        };
    }

    /**
     * Create a manual custom tuition or materials fee invoice.
     */
    public function createCustomInvoice(CreateCustomInvoiceRequest $request)
    {
        $user = auth()->user();

        $validated = $request->validated();

        $invoiceRef = $this->billing->createCustomInvoice(
            $user,
            $validated['description'],
            (float) $validated['amount'],
            $validated['course_id'] ?? null
        );

        return redirect()->route('parent.payments')
            ->with('success', "✓ New tuition invoice #{$invoiceRef} created successfully.");
    }
}
