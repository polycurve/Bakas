<?php

namespace Tests\Feature\Stage9;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EvidenceUploadTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
    /**
     * @return array{instructor: User, sectionId: int, entryId: int}
     */
    private function buildPreSection(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create(['role_code' => 'STUDENT']);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'IT'.$suffix, 'subject_title' => 'Synthetic Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id, 'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('11', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'sectionId', 'entryId');
    }

    public function test_instructor_can_upload_evidence_and_authorized_users_can_download_it(): void
    {
        $ctx = $this->buildPreSection();
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $outsider = User::factory()->create(['role_code' => 'STUDENT']);

        $file = UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf');

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic evidence upload test.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_file' => $file,
            ])
            ->assertRedirect();
        // no specific redirect assertion needed beyond success; ensure no validation errors
        $request = DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->first();

        $this->assertNotNull($request, 'Change request should be created with the uploaded evidence.');
        $this->assertMatchesRegularExpression(
            '/^ev1:[0-9a-f\-]{36}\.pdf:[0-9a-f]{64}$/',
            (string) $request->evidence_reference
        );

        $fileName = explode(':', (string) $request->evidence_reference)[1];
        $path = storage_path('app/private/evidence/'.$fileName);
        $expectedHash = explode(':', (string) $request->evidence_reference)[2];

        $this->assertFileExists($path);
        $this->assertSame($expectedHash, hash_file('sha256', $path));

        // Batch E-2: no scanner configured => upload is quarantined as unscanned and
        // all downloads are blocked server-side until a clean scan or Registrar override.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$request->change_request_id.'/evidence')
            ->assertStatus(423);
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/changes/'.$request->change_request_id.'/evidence')
            ->assertStatus(423);
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$request->change_request_id)
            ->assertOk()
            ->assertSee('data-evidence-scan-state="unscanned"', false);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/changes/'.$request->change_request_id.'/evidence/override', [
                'reason' => 'Synthetic registrar override for evidence upload test.',
            ])->assertRedirect();

        // After override: requester and Registrar can download; unrelated student is forbidden.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$request->change_request_id.'/evidence')
            ->assertOk();

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/changes/'.$request->change_request_id.'/evidence')
            ->assertOk();

        $this->actingAs($outsider)->withSession($this->activeSession())
            ->get('/changes/'.$request->change_request_id.'/evidence')
            ->assertForbidden();

        // Tampered file fails the integrity check.
        file_put_contents($path, 'tampered-bytes');
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$request->change_request_id.'/evidence')
            ->assertStatus(409);

        Storage::disk('local')->delete('evidence/'.$fileName);
    }

    public function test_disallowed_evidence_extension_and_oversized_files_are_rejected(): void
    {
        $ctx = $this->buildPreSection();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', [
                'reason_code' => 'OTHER',
                'reason_text' => 'Disallowed file type test.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_file' => UploadedFile::fake()->create('payload.php', 5, 'application/x-php'),
            ])
            ->assertSessionHasErrors('evidence_file');

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', [
                'reason_code' => 'OTHER',
                'reason_text' => 'Oversized file test.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_file' => UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf'),
            ])
            ->assertSessionHasErrors('evidence_file');

        $this->assertSame(0, DB::table('grade_change_requests')->count());
    }

    public function test_download_returns_404_when_a_request_has_no_evidence_file(): void
    {
        $ctx = $this->buildPreSection();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'No evidence file test.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_reference' => 'Paper record at Registrar office',
            ])
            ->assertRedirect();

        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->value('change_request_id');

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')
            ->assertNotFound();
    }
}
