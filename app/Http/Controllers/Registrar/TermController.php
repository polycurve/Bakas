<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TermController extends Controller
{
    public function index(): View
    {
        $terms = DB::table('academic_terms')
            ->orderByDesc('starts_on')
            ->orderBy('term_code')
            ->get();

        return view('registrar.terms.index', ['terms' => $terms]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, null, $validated);

        return redirect()->route('registrar.terms.index')->with('status', 'Term created.');
    }

    public function update(Request $request, int $term): RedirectResponse
    {
        abort_if(DB::table('academic_terms')->where('term_id', $term)->doesntExist(), 404);

        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, $term, $validated);

        return redirect()->route('registrar.terms.index')->with('status', 'Term updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'term_code' => ['required', 'string', 'max:30'],
            'academic_year' => ['required', 'string', 'max:20'],
            'semester_name' => ['required', 'string', 'max:30'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'term_status' => ['required', Rule::in(['DRAFT', 'ACTIVE', 'CLOSED'])],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function save(int $actorId, ?int $termId, array $validated): void
    {
        try {
            DB::transaction(function () use ($actorId, $termId, $validated): void {
                DB::select(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveAcademicTerm
                        @actor_user_id = ?, @term_code = ?, @academic_year = ?, @semester_name = ?,
                        @starts_on = ?, @ends_on = ?, @term_status = ?, @term_id = @id OUTPUT;
                     SELECT @id AS term_id;',
                    [
                        $termId,
                        $actorId,
                        $validated['term_code'],
                        $validated['academic_year'],
                        $validated['semester_name'],
                        $validated['starts_on'],
                        $validated['ends_on'],
                        $validated['term_status'],
                    ]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'term_code' => 'The term could not be saved. The code may already exist or the dates are invalid.',
            ]);
        }
    }
}
