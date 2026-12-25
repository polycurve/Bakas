<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConcernController extends Controller
{
    private const STAFF_ROLES = ['INSTRUCTOR', 'REGISTRAR', 'PROGRAM_HEAD', 'COLLEGE_DEAN', 'VPAA'];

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
                ['st.display_name as student_name', 'sub.subject_code', 's.section_code', 't.term_code', 's.instructor_user_id']
            ));

        abort_if($row === null, 404);

        $isStudentOwner = $user->role_code === 'STUDENT' && (int) $row->student_user_id === (int) $user->user_id;

        $canRespond = match ($user->role_code) {
            'INSTRUCTOR' => (int) $row->instructor_user_id === (int) $user->user_id,
            'REGISTRAR', 'PROGRAM_HEAD', 'COLLEGE_DEAN', 'VPAA' => true,
            default => false,
        };

        abort_unless($isStudentOwner || $canRespond, 403);

        return view('concerns.show', ['ticket' => $row, 'canRespond' => $canRespond]);
    }

    public function update(Request $request, int $ticket): RedirectResponse
    {
        $user = $request->user();

        abort_unless(in_array($user->role_code, self::STAFF_ROLES, true), 403);

        $validated = $request->validate([
            'ticket_status' => ['required', Rule::in(['OPEN', 'IN_REVIEW', 'RESOLVED', 'CLOSED'])],
            'staff_response' => ['nullable', 'string', 'max:3000'],
        ]);

        try {
            DB::statement(
                'EXEC dbo.usp_UpdateGradeConcernTicket
                    @actor_user_id = ?, @ticket_id = ?, @ticket_status = ?, @staff_response = ?, @assigned_to = ?',
                [$user->user_id, $ticket, $validated['ticket_status'], $validated['staff_response'] ?? null, null]
            );
        } catch (QueryException) {
            throw ValidationException::withMessages(['ticket_status' => 'The concern could not be updated.']);
        }

        return redirect()->route('concerns.show', $ticket)->with('status', 'Concern updated.');
    }
}
