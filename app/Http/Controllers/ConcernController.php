<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Ui\StudentReference;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConcernController extends Controller
{
    public const STAFF_LIST_ROLES = ['REGISTRAR', 'INSTRUCTOR', 'PROGRAM_HEAD', 'COLLEGE_DEAN'];

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(in_array($user->role_code, self::STAFF_LIST_ROLES, true), 403);

        $statusFilter = strtoupper((string) $request->query('status', 'ALL'));
        $allowedStatuses = ['ALL', 'OPEN', 'IN_REVIEW', 'RESOLVED', 'CLOSED'];
        if (! in_array($statusFilter, $allowedStatuses, true)) {
            $statusFilter = 'ALL';
        }

        $query = DB::table('grade_concern_tickets as g')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'g.enrollment_id')
            ->join('users as st', 'st.user_id', '=', 'g.student_user_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id');

        self::scopeQuery($query, $user);

        if ($statusFilter !== 'ALL') {
            $query->where('g.ticket_status', $statusFilter);
        }

        $tickets = $query
            ->orderByRaw("CASE g.ticket_status WHEN 'OPEN' THEN 0 WHEN 'IN_REVIEW' THEN 1 WHEN 'RESOLVED' THEN 2 ELSE 3 END")
            ->orderByDesc('g.opened_at_utc')
            ->orderByDesc('g.ticket_id')
            ->paginate(25, [
                'g.ticket_id',
                'g.category',
                'g.message',
                'g.ticket_status',
                'g.staff_response',
                'g.assigned_to',
                'g.opened_at_utc',
                'g.resolved_at_utc',
                'st.display_name as student_name',
                'st.student_number',
                'sub.subject_code',
                's.section_code',
                't.term_code',
                's.instructor_user_id',
            ])
            ->withQueryString();

        $isMasked = $user->role_code === 'PROGRAM_HEAD';

        if ($isMasked) {
            $tickets->getCollection()->transform(static function (object $row): object {
                $row->student_name = StudentReference::maskName((string) $row->student_name);
                $row->student_number = StudentReference::maskNumber($row->student_number);

                return $row;
            });
        }

        return view('concerns.index', [
            'tickets' => $tickets,
            'statusFilter' => $statusFilter,
            'isMasked' => $isMasked,
        ]);
    }

    public function show(Request $request, int $ticket): View
    {
        $user = $request->user();

        $row = DB::table('grade_concern_tickets as g')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'g.enrollment_id')
            ->join('users as st', 'st.user_id', '=', 'g.student_user_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->where('g.ticket_id', $ticket)
            ->first(array_merge(
                ['g.*'],
                [
                    'st.display_name as student_name',
                    'st.student_number',
                    'sub.subject_code',
                    's.section_code',
                    't.term_code',
                    's.department_id',
                    's.instructor_user_id',
                    's.program_head_user_id',
                    's.college_dean_user_id',
                ]
            ));

        abort_if($row === null, 404);

        $isStudentOwner = $user->role_code === 'STUDENT' && (int) $row->student_user_id === (int) $user->user_id;

        $isAssignedStaff = $row->assigned_to !== null && (int) $row->assigned_to === (int) $user->user_id;
        $canRespond = $user->role_code === 'REGISTRAR'
            || ($user->role_code === 'INSTRUCTOR' && (int) $row->instructor_user_id === (int) $user->user_id)
            || $isAssignedStaff;
        $canReadAsApprover = self::canReadAsApprover($user, $row);

        abort_unless($isStudentOwner || $canRespond || $canReadAsApprover, 403);

        $isMasked = $user->role_code === 'PROGRAM_HEAD' && ! $isStudentOwner;

        if ($isMasked) {
            $row->student_name = StudentReference::maskName((string) $row->student_name);
            $row->student_number = StudentReference::maskNumber($row->student_number);
        }

        return view('concerns.show', [
            'ticket' => $row,
            'canRespond' => $canRespond,
            'isMasked' => $isMasked,
            'nextStatuses' => self::nextStatusesFor((string) $row->ticket_status),
        ]);
    }

    /**
     * Scope concern ticket queries to records visible to the signed-in staff member.
     * Mirrors ChangeQueueController approver scoping for PROGRAM_HEAD and COLLEGE_DEAN.
     */
    public static function scopeQuery(Builder $query, User $user): void
    {
        if ($user->role_code === 'REGISTRAR') {
            return;
        }

        if ($user->role_code === 'INSTRUCTOR') {
            $query->where(function (Builder $scoped) use ($user): void {
                $scoped->where('s.instructor_user_id', $user->user_id)
                    ->orWhere('g.assigned_to', $user->user_id);
            });

            return;
        }

        if ($user->role_code === 'PROGRAM_HEAD') {
            $query->where(function (Builder $scoped) use ($user): void {
                $scoped->where('s.program_head_user_id', $user->user_id)
                    ->orWhere(function (Builder $fallback) use ($user): void {
                        $fallback->whereNull('s.program_head_user_id')
                            ->where('s.department_id', $user->department_id);
                    })
                    ->orWhere('g.assigned_to', $user->user_id);
            });

            return;
        }

        if ($user->role_code === 'COLLEGE_DEAN') {
            $query->where(function (Builder $scoped) use ($user): void {
                $scoped->where('s.college_dean_user_id', $user->user_id)
                    ->orWhere(function (Builder $fallback) use ($user): void {
                        $fallback->whereNull('s.college_dean_user_id')
                            ->where('s.department_id', $user->department_id);
                    })
                    ->orWhere('g.assigned_to', $user->user_id);
            });

            return;
        }

        $query->whereRaw('1 = 0');
    }

    private static function canReadAsApprover(User $user, object $row): bool
    {
        if ($user->role_code === 'PROGRAM_HEAD') {
            return (int) ($row->program_head_user_id ?? 0) === (int) $user->user_id
                || ($row->program_head_user_id === null && $user->department_id !== null && (int) $row->department_id === (int) $user->department_id);
        }

        if ($user->role_code === 'COLLEGE_DEAN') {
            return (int) ($row->college_dean_user_id ?? 0) === (int) $user->user_id
                || ($row->college_dean_user_id === null && $user->department_id !== null && (int) $row->department_id === (int) $user->department_id);
        }

        return false;
    }

    public function update(Request $request, int $ticket): RedirectResponse
    {
        $row = DB::table('grade_concern_tickets as g')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'g.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->where('g.ticket_id', $ticket)
            ->first(['g.assigned_to', 'g.ticket_status', 's.instructor_user_id']);

        abort_if($row === null, 404);

        $user = $request->user();
        $canRespond = $user->role_code === 'REGISTRAR'
            || ($user->role_code === 'INSTRUCTOR' && (int) $row->instructor_user_id === (int) $user->user_id)
            || ($row->assigned_to !== null && (int) $row->assigned_to === (int) $user->user_id);

        abort_unless($canRespond, 403);

        $validated = $request->validate([
            'ticket_status' => ['required', Rule::in(['OPEN', 'IN_REVIEW', 'RESOLVED', 'CLOSED'])],
            'staff_response' => ['nullable', 'string', 'max:3000'],
        ]);

        $currentStatus = (string) $row->ticket_status;

        if (! in_array((string) $validated['ticket_status'], self::nextStatusesFor($currentStatus), true)) {
            throw ValidationException::withMessages([
                'ticket_status' => match ($currentStatus) {
                    'OPEN' => 'Move the concern to In review first; only an in-review concern can be resolved or closed.',
                    'IN_REVIEW' => 'An in-review concern can only move to Resolved or Closed.',
                    default => 'This concern is already in a final status; no further status changes are allowed.',
                },
            ]);
        }

        try {
            DB::transaction(function () use ($user, $ticket, $validated): void {
                DB::statement(
                    'EXEC dbo.usp_UpdateGradeConcernTicket
                        @actor_user_id = ?, @ticket_id = ?, @ticket_status = ?, @staff_response = ?, @assigned_to = ?',
                    [$user->user_id, $ticket, $validated['ticket_status'], $validated['staff_response'] ?? null, null]
                );
            });
        } catch (QueryException $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'Invalid concern ticket status transition')) {
                throw ValidationException::withMessages([
                    'ticket_status' => 'That status change is not allowed from the current ticket status.',
                ]);
            }

            if (str_contains($message, 'not authorized to respond to concern tickets')) {
                throw ValidationException::withMessages([
                    'ticket_status' => 'You are not authorized to update this concern ticket.',
                ]);
            }

            if (str_contains($message, 'Ticket status must be')) {
                throw ValidationException::withMessages([
                    'ticket_status' => 'Choose one of the available ticket statuses.',
                ]);
            }

            throw ValidationException::withMessages(['ticket_status' => 'The concern could not be updated.']);
        }

        return redirect()->route('concerns.show', $ticket)->with('status', 'Concern updated.');
    }

    /**
     * Legal next statuses for the concern ticket state machine
     * (OPEN -> IN_REVIEW -> RESOLVED|CLOSED; terminal otherwise).
     *
     * @return array<int, string>
     */
    private static function nextStatusesFor(string $currentStatus): array
    {
        return match ($currentStatus) {
            'OPEN' => ['IN_REVIEW'],
            'IN_REVIEW' => ['RESOLVED', 'CLOSED'],
            default => [],
        };
    }
}
