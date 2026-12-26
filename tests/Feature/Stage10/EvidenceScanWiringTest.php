<?php

namespace Tests\Feature\Stage10;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Evidence malware-scan wiring: config-gated scanner service, fail-closed
 * when configured (infected or unavailable reject before any DB row or
 * stored file exists), unchanged allowlist behaviour when disabled.
 */
class EvidenceScanWiringTest extends TestCase
{
    use DatabaseMigrations;

    private string $scannerDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scannerDir = sys_get_temp_dir().'/bakas-evidence-scan-'.uniqid();
        mkdir($this->scannerDir, 0777, true);

        file_put_contents($this->scannerDir.'/clean.php', '<?php exit(0);');
        file_put_contents($this->scannerDir.'/infected.php', "<?php fwrite(STDOUT, 'threat found'); exit(2);");
        file_put_contents($this->scannerDir.'/broken.php', '<?php exit(7);');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->scannerDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->scannerDir);

        parent::tearDown();
    }

    /**
     * @return array<string, int>
     */
    private function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

    private function scannerCommand(string $script): string
    {
        return escapeshellarg(PHP_BINARY).' '.escapeshellarg($this->scannerDir.'/'.$script).' {file}';
    }

    /**
     * @return array{instructor: User, entryId: int}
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
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('33', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'entryId');
    }

    private function uploadEvidence(User $instructor, int $entryId): mixed
    {
        return $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic scan wiring test.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_file' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
            ]);
    }

    private function evidenceFileCount(): int
    {
        return count(Storage::disk('local')->files('evidence'));
    }

    private function cleanupStoredEvidence(int $entryId): void
    {
        $reference = DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->value('evidence_reference');
        if (is_string($reference) && str_starts_with($reference, 'ev1:')) {
            Storage::disk('local')->delete('evidence/'.explode(':', $reference)[1]);
        }
    }

    public function test_upload_proceeds_when_scanner_is_not_configured(): void
    {
        config(['bakas.evidence.scan_command' => null]);
        $ctx = $this->buildPreSection();

        $this->uploadEvidence($ctx['instructor'], $ctx['entryId'])->assertRedirect();

        $this->assertSame(1, DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->count());
        $this->cleanupStoredEvidence($ctx['entryId']);
    }

    public function test_clean_scan_allows_upload(): void
    {
        config(['bakas.evidence.scan_command' => $this->scannerCommand('clean.php')]);
        $ctx = $this->buildPreSection();

        $this->uploadEvidence($ctx['instructor'], $ctx['entryId'])->assertRedirect();

        $this->assertSame(1, DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->count());
        $this->cleanupStoredEvidence($ctx['entryId']);
    }

    public function test_infected_scan_rejects_upload_before_any_persistence(): void
    {
        config(['bakas.evidence.scan_command' => $this->scannerCommand('infected.php')]);
        $ctx = $this->buildPreSection();
        $filesBefore = $this->evidenceFileCount();

        $this->uploadEvidence($ctx['instructor'], $ctx['entryId'])
            ->assertSessionHasErrors('evidence_file');

        $this->assertSame(0, DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->count());
        $this->assertSame($filesBefore, $this->evidenceFileCount());
        $this->assertSame(1, DB::table('audit_logs')->where('event_name', 'EVIDENCE_SCAN_REJECTED')->where('result', 'FAILURE')->count());
    }

    public function test_broken_scanner_fails_closed(): void
    {
        config(['bakas.evidence.scan_command' => $this->scannerCommand('broken.php')]);
        $ctx = $this->buildPreSection();
        $filesBefore = $this->evidenceFileCount();

        $this->uploadEvidence($ctx['instructor'], $ctx['entryId'])
            ->assertSessionHasErrors('evidence_file');

        $this->assertSame(0, DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->count());
        $this->assertSame($filesBefore, $this->evidenceFileCount());
    }

    public function test_template_without_file_placeholder_fails_closed(): void
    {
        config(['bakas.evidence.scan_command' => escapeshellarg(PHP_BINARY).' '.escapeshellarg($this->scannerDir.'/clean.php')]);
        $ctx = $this->buildPreSection();

        $this->uploadEvidence($ctx['instructor'], $ctx['entryId'])
            ->assertSessionHasErrors('evidence_file');

        $this->assertSame(0, DB::table('grade_change_requests')->where('grade_entry_id', $ctx['entryId'])->count());
    }
}
