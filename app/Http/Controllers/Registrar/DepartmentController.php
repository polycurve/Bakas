<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        $departments = DB::table('academic_departments')
            ->orderBy('department_code')
            ->get();

        return view('registrar.departments.index', ['departments' => $departments]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, null, $validated);

        return redirect()->route('registrar.departments.index')->with('status', 'Department created.');
    }

    public function update(Request $request, int $department): RedirectResponse
    {
        abort_if(DB::table('academic_departments')->where('department_id', $department)->doesntExist(), 404);

        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, $department, $validated);

        return redirect()->route('registrar.departments.index')->with('status', 'Department updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'department_code' => ['required', 'string', 'max:30'],
            'department_name' => ['required', 'string', 'max:160'],
            'college_name' => ['required', 'string', 'max:160'],
            'parent_department_id' => ['nullable', 'integer', 'exists:academic_departments,department_id'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function save(int $actorId, ?int $departmentId, array $validated): void
    {
        try {
            DB::transaction(function () use ($actorId, $departmentId, $validated): void {
                DB::select(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveAcademicDepartment
                        @actor_user_id = ?, @department_code = ?, @department_name = ?, @college_name = ?, @is_active = ?,
                        @department_id = @id OUTPUT, @parent_department_id = ?;
                     SELECT @id AS department_id;',
                    [
                        $departmentId,
                        $actorId,
                        $validated['department_code'],
                        $validated['department_name'],
                        $validated['college_name'],
                        $validated['is_active'] ? 1 : 0,
                        $validated['parent_department_id'] ?? null,
                    ]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'department_code' => 'The department could not be saved. The code may already exist or the parent is invalid.',
            ]);
        }
    }
}
