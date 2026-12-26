<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function index(): View
    {
        $subjects = DB::table('subjects as s')
            ->join('academic_departments as d', 'd.department_id', '=', 's.department_id')
            ->orderBy('s.subject_code')
            ->get([
                's.subject_id',
                's.department_id',
                's.subject_code',
                's.subject_title',
                's.units',
                's.is_academic',
                's.includes_in_gwa',
                's.is_active',
                'd.department_code',
            ]);

        $departments = DB::table('academic_departments')
            ->orderBy('department_code')
            ->get(['department_id', 'department_code', 'department_name']);

        return view('registrar.subjects.index', [
            'subjects' => $subjects,
            'departments' => $departments,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, null, $validated);

        return redirect()->route('registrar.subjects.index')->with('status', 'Subject created.');
    }

    public function update(Request $request, int $subject): RedirectResponse
    {
        abort_if(DB::table('subjects')->where('subject_id', $subject)->doesntExist(), 404);

        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, $subject, $validated);

        return redirect()->route('registrar.subjects.index')->with('status', 'Subject updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'department_id' => ['required', 'integer', 'exists:academic_departments,department_id'],
            'subject_code' => ['required', 'string', 'max:40'],
            'subject_title' => ['required', 'string', 'max:180'],
            'units' => ['required', 'numeric', 'min:0.01', 'max:999.99'],
            'is_academic' => ['required', 'boolean'],
            'includes_in_gwa' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function save(int $actorId, ?int $subjectId, array $validated): void
    {
        try {
            DB::transaction(function () use ($actorId, $subjectId, $validated): void {
                DB::select(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveSubject
                        @actor_user_id = ?, @department_id = ?, @subject_code = ?, @subject_title = ?, @units = ?,
                        @is_academic = ?, @includes_in_gwa = ?, @is_active = ?, @subject_id = @id OUTPUT;
                     SELECT @id AS subject_id;',
                    [
                        $subjectId,
                        $actorId,
                        $validated['department_id'],
                        $validated['subject_code'],
                        $validated['subject_title'],
                        $validated['units'],
                        $validated['is_academic'] ? 1 : 0,
                        $validated['includes_in_gwa'] ? 1 : 0,
                        $validated['is_active'] ? 1 : 0,
                    ]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'subject_code' => 'The subject could not be saved. The department+code may already exist or the units are invalid.',
            ]);
        }
    }
}
