<?php

namespace Tests\Feature\Registrar;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AcademicStructureTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
    private function registrar(): User
    {
        return User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
    }

    private function makeDepartment(string $code = 'ICT'): int
    {
        return DB::table('academic_departments')->insertGetId([
            'department_code' => $code,
            'department_name' => 'Synthetic '.$code,
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
    }

    private function makeTerm(User $actor, string $code = '2026-2027-1'): int
    {
        return DB::table('academic_terms')->insertGetId([
            'term_code' => $code,
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $actor->user_id,
        ]);
    }

    private function makeSubject(int $departmentId, string $code = 'IT101'): int
    {
        return DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => $code,
            'subject_title' => 'Synthetic Subject '.$code,
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
    }

    public function test_non_registrars_cannot_access_registrar_academic_routes(): void
    {
        foreach (['STUDENT', 'INSTRUCTOR', 'ADMINISTRATOR'] as $role) {
            $user = User::factory()->create(array_merge(
                ['role_code' => $role],
                $role === 'STUDENT' ? [] : ['two_factor_confirmed_at' => now()]
            ));

            $this->actingAs($user)->withSession($this->activeSession())
                ->get('/registrar/departments')->assertForbidden();

            $this->actingAs($user)->withSession($this->activeSession())
                ->post('/registrar/departments', [
                    'department_code' => 'NOPE',
                    'department_name' => 'Nope',
                    'college_name' => 'Nope',
                    'is_active' => 1,
                ])->assertForbidden();
        }
    }

    public function test_registrar_can_view_academic_structure_pages(): void
    {
        $registrar = $this->registrar();

        foreach (['/registrar/departments', '/registrar/terms', '/registrar/subjects', '/registrar/sections'] as $uri) {
            $this->actingAs($registrar)->withSession($this->activeSession())
                ->get($uri)->assertOk();
        }
    }

    public function test_registrar_can_create_and_update_department_and_duplicate_code_is_rejected(): void
    {
        $registrar = $this->registrar();

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/departments', [
            'department_code' => 'ICT',
            'department_name' => 'Information Technology',
            'college_name' => 'College of Computer Studies',
            'is_active' => 1,
        ])->assertRedirect(route('registrar.departments.index'));

        $department = DB::table('academic_departments')->where('department_code', 'ICT')->first();
        $this->assertNotNull($department);
        $this->assertSame('Information Technology', $department->department_name);

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'DEPARTMENT_SAVED',
            'target_id' => (string) $department->department_id,
        ]);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->patch('/registrar/departments/'.$department->department_id, [
                'department_code' => 'ICT',
                'department_name' => 'IT Department',
                'college_name' => 'College of Computer Studies',
                'is_active' => 1,
            ])->assertRedirect(route('registrar.departments.index'));

        $this->assertSame('IT Department', DB::table('academic_departments')->where('department_id', $department->department_id)->value('department_name'));

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/departments', [
            'department_code' => 'ICT',
            'department_name' => 'Duplicate',
            'college_name' => 'X',
            'is_active' => 1,
        ])->assertSessionHasErrors('department_code');
    }

    public function test_registrar_can_create_and_update_term_and_invalid_dates_are_rejected(): void
    {
        $registrar = $this->registrar();

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/terms', [
            'term_code' => '2026-2027-1',
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
        ])->assertRedirect(route('registrar.terms.index'));

        $term = DB::table('academic_terms')->where('term_code', '2026-2027-1')->first();
        $this->assertNotNull($term);
        $this->assertSame('ACTIVE', $term->term_status);
        $this->assertSame($registrar->user_id, (int) $term->created_by);

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/terms', [
            'term_code' => 'BAD-TERM',
            'academic_year' => '2026-2027',
            'semester_name' => 'First',
            'starts_on' => '2026-12-18',
            'ends_on' => '2026-08-17',
            'term_status' => 'ACTIVE',
        ])->assertSessionHasErrors('ends_on');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->patch('/registrar/terms/'.$term->term_id, [
                'term_code' => '2026-2027-1',
                'academic_year' => '2026-2027',
                'semester_name' => 'First Semester',
                'starts_on' => '2026-08-17',
                'ends_on' => '2026-12-18',
                'term_status' => 'CLOSED',
            ])->assertRedirect(route('registrar.terms.index'));

        $this->assertSame('CLOSED', DB::table('academic_terms')->where('term_id', $term->term_id)->value('term_status'));
    }

    public function test_registrar_can_create_subject_and_duplicate_subject_code_is_rejected(): void
    {
        $registrar = $this->registrar();
        $departmentId = $this->makeDepartment();

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/subjects', [
            'department_id' => $departmentId,
            'subject_code' => 'IT101',
            'subject_title' => 'Introduction to Computing',
            'units' => '3.00',
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('registrar.subjects.index'));

        $subject = DB::table('subjects')->where('subject_code', 'IT101')->first();
        $this->assertNotNull($subject);
        $this->assertSame('3.00', (string) $subject->units);

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/subjects', [
            'department_id' => $departmentId,
            'subject_code' => 'IT101',
            'subject_title' => 'Duplicate',
            'units' => '3.00',
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ])->assertSessionHasErrors('subject_code');
    }

    public function test_registrar_can_create_section_and_manage_roster(): void
    {
        $registrar = $this->registrar();
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($registrar);
        $subjectId = $this->makeSubject($departmentId);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/sections', [
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'BSIT-1A',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => '2026-12-19T23:59',
            'late_change_cutoff_utc' => '2027-01-02T23:59',
            'section_status' => 'OPEN',
        ])->assertRedirect(route('registrar.sections.index'));

        $section = DB::table('class_sections')->where('section_code', 'BSIT-1A')->first();
        $this->assertNotNull($section);
        $this->assertSame('OPEN', $section->section_status);

        $this->assertDatabaseHas('audit_logs', [
            'event_name' => 'SECTION_SAVED',
            'target_id' => (string) $section->section_id,
        ]);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/sections/'.$section->section_id.'/enrollments')
            ->assertOk();

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/sections/'.$section->section_id.'/enrollments', [
                'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED',
            ])->assertRedirect(route('registrar.sections.enrollments', $section->section_id));

        $enrollment = DB::table('enrollments')
            ->where('section_id', $section->section_id)
            ->where('student_user_id', $student->user_id)
            ->first();
        $this->assertNotNull($enrollment);
        $this->assertSame('ENROLLED', $enrollment->enrollment_status);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/sections/'.$section->section_id.'/enrollments', [
                'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED',
            ])->assertSessionHasErrors('student_user_id');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/sections/'.$section->section_id.'/enrollments', [
                'student_user_id' => $instructor->user_id,
                'enrollment_status' => 'ENROLLED',
            ])->assertSessionHasErrors('student_user_id');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->patch('/registrar/sections/'.$section->section_id.'/enrollments/'.$enrollment->enrollment_id, [
                'enrollment_status' => 'DROPPED',
            ])->assertRedirect(route('registrar.sections.enrollments', $section->section_id));

        $this->assertSame('DROPPED', DB::table('enrollments')->where('enrollment_id', $enrollment->enrollment_id)->value('enrollment_status'));
    }

    public function test_registrar_index_pages_render_with_existing_data(): void
    {
        $registrar = $this->registrar();
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/departments', [
            'department_code' => 'ICT', 'department_name' => 'IT', 'college_name' => 'CCS', 'is_active' => 1,
        ]);
        $departmentId = (int) DB::table('academic_departments')->where('department_code', 'ICT')->value('department_id');

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/terms', [
            'term_code' => 'T1', 'academic_year' => '2026-2027', 'semester_name' => 'First',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE',
        ]);
        $termId = (int) DB::table('academic_terms')->where('term_code', 'T1')->value('term_id');

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/subjects', [
            'department_id' => $departmentId, 'subject_code' => 'IT101', 'subject_title' => 'Intro',
            'units' => '3.00', 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $subjectId = (int) DB::table('subjects')->where('subject_code', 'IT101')->value('subject_id');

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/sections', [
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'A1',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => '2026-12-19T23:59',
            'late_change_cutoff_utc' => '2027-01-01T23:59', 'section_status' => 'OPEN',
        ]);
        $sectionId = (int) DB::table('class_sections')->where('section_code', 'A1')->value('section_id');

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/sections/'.$sectionId.'/enrollments', [
            'student_user_id' => $student->user_id, 'enrollment_status' => 'ENROLLED',
        ]);

        foreach ([
            '/registrar/departments',
            '/registrar/terms',
            '/registrar/subjects',
            '/registrar/sections',
            '/registrar/sections/'.$sectionId.'/enrollments',
        ] as $uri) {
            $this->actingAs($registrar)->withSession($this->activeSession())->get($uri)->assertOk();
        }
    }

    public function test_section_cutoff_must_not_precede_the_submission_deadline(): void
    {
        $registrar = $this->registrar();
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($registrar);
        $subjectId = $this->makeSubject($departmentId);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/sections', [
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'BSIT-1B',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => '2026-12-19T23:59',
            'late_change_cutoff_utc' => '2026-12-01T23:59',
            'section_status' => 'OPEN',
        ])->assertSessionHasErrors('late_change_cutoff_utc');
    }

    public function test_section_cutoff_at_the_two_week_handbook_limit_is_accepted(): void
    {
        $registrar = $this->registrar();
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($registrar);
        $subjectId = $this->makeSubject($departmentId);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);

        // Deadline 2026-12-19T23:59 + 14 days (SEAIT Student Handbook 2026 §7.3.5) is the limit.
        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/sections', [
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'BSIT-1C',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => '2026-12-19T23:59',
            'late_change_cutoff_utc' => '2027-01-02T23:59',
            'section_status' => 'OPEN',
        ])->assertRedirect(route('registrar.sections.index'));

        $this->assertSame(1, DB::table('class_sections')->where('section_code', 'BSIT-1C')->count());
    }

    public function test_section_cutoff_may_not_exceed_two_weeks_after_the_submission_deadline(): void
    {
        $registrar = $this->registrar();
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($registrar);
        $subjectId = $this->makeSubject($departmentId);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);

        // One minute past deadline + 14 days is rejected (SEAIT Student Handbook 2026 §7.3.5).
        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/sections', [
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'BSIT-2A',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => '2026-12-19T23:59',
            'late_change_cutoff_utc' => '2027-01-03T00:00',
            'section_status' => 'OPEN',
        ])->assertSessionHasErrors('late_change_cutoff_utc');

        $this->assertSame(0, DB::table('class_sections')->where('section_code', 'BSIT-2A')->count());
    }

    public function test_save_class_section_procedure_rejects_cutoff_beyond_two_weeks(): void
    {
        $registrar = $this->registrar();
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($registrar);
        $subjectId = $this->makeSubject($departmentId);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR']);

        try {
            DB::transaction(function () use ($registrar, $departmentId, $termId, $subjectId, $instructor): void {
                DB::select(
                    'DECLARE @id BIGINT = NULL;
                     EXEC dbo.usp_SaveClassSection
                        @actor_user_id = ?, @term_id = ?, @subject_id = ?, @department_id = ?, @section_code = ?,
                        @instructor_user_id = ?, @grade_submission_deadline_utc = ?, @late_change_cutoff_utc = ?,
                        @section_status = ?, @section_id = @id OUTPUT;
                     SELECT @id AS section_id;',
                    [
                        $registrar->user_id, $termId, $subjectId, $departmentId, 'BSIT-2B',
                        $instructor->user_id, '2026-12-19 23:59:00', '2027-01-03 00:00:00', 'OPEN',
                    ]
                );
            });
            $this->fail('Expected the procedure to reject a cutoff beyond deadline + 14 days.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('14 days', $e->getMessage());
        }

        $this->assertSame(0, DB::table('class_sections')->where('section_code', 'BSIT-2B')->count());
    }
}
