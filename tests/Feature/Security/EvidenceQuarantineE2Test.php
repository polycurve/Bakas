<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Batch E-2 finding 4: evidence scanning/quarantine.
 *
 * - No scanner configured => uploaded evidence is quarantined as UNSCANNED,
 *   visible on the review screen, never claimed scanned, and downloads are
 *   blocked server-side until a clean scan or a reasoned Registrar override.
 * - Config-driven scanner: clean => CLEAN, infected/unavailable => rejected
 *   fail-closed before persistence.
 * - Registrar override requires a reason, is role-restricted and audited.
 * - Registrar rescan only marks CLEAN when the configured scanner passes.
 */
class EvidenceQuarantineE2Test extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    private string $scannerDir;

    /** @var array<int, string> */
    private array $storedFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
            'bakas.evidence.scan_command' => null,
        ]);

        $this->scannerDir = sys_get_temp_dir().'/bakas-e2-scan-'.uniqid();
        mkdir($this->scannerDir, 0777, true);
        file_put_contents($this->scannerDir.'/clean.php', '<?php exit(0);');
        file_put_contents($this->scannerDir.'/infected.php', "<?php fwrite(STDOUT, 'threat found'); exit(2);");
        file_put_contents($this->scannerDir.'/broken.php', '<?php exit(7);');
    }

    protected function tearDown(): void
    {
        foreach ($this->storedFiles as $file) {
            @unlink($file);
        }
        foreach (glob($this->scannerDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->scannerDir);

        parent::tearDown();
    }

    private function scannerCommand(string $script): string
    {
        return escapeshellarg(PHP_BINARY).' '.escapeshellarg($this->scannerDir.'/'.$script).' {file}';
    }

    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function staff(string $role, array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'role_code' => $role,
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ], $overrides));

        return User::find($user->user_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = $this->staff('INSTRUCTOR');
        $ph = $this->staff('PROGRAM_HEAD');
        $dean = $this->staff('COLLEGE_DEAN');
        $registrar = $this->staff('REGISTRAR');
        $student = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-'.$suffix]);
        $outsider = User::factory()->create(['role_code' => 'STUDENT']);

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
            'program_head_user_id' => $ph->user_id,
            'college_dean_user_id' => $dean->user_id,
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
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('44', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );

        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        return compact('instructor', 'ph', 'dean', 'registrar', 'student', 'outsider', 'sectionId', 'entryId');
    }

    private function uploadEvidence(User $instructor, int $entryId): void
    {
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic evidence quarantine test.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_file' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
            ])->assertRedirect();
    }

    private function requestIdFor(int $entryId): int
    {
        $id = (int) DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->value('change_request_id');

        $reference = (string) DB::table('grade_change_requests')->where('change_request_id', $id)->value('evidence_reference');
        if (str_starts_with($reference, 'ev1:')) {
            $parts = explode(':', $reference);
            $this->storedFiles[] = storage_path('app/private/evidence/'.$parts[1]);
        }

        return $id;
    }

    public function test_no_scanner_quarantines_upload_as_unscanned_and_blocks_download_server_side(): void
    {
        config(['bakas.evidence.scan_command' => null]);
        $ctx = $this->buildScenario();
        $this->uploadEvidence($ctx['instructor'], $ctx['entryId']);
        $requestId = $this->requestIdFor($ctx['entryId']);

        // Quarantine event recorded; never claims scanned.
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_category', 'EVIDENCE')
            ->where('event_name', 'EVIDENCE_QUARANTINED')
            ->where('target_type', 'grade_change_requests')
            ->where('target_id', (string) $requestId)
            ->where('result', 'SUCCESS')
            ->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_SCAN_CLEAN')->count());

        // Requester, assigned approver and Registrar are all blocked server-side while unscanned.
        foreach ([$ctx['instructor'], $ctx['ph'], $ctx['dean'], $ctx['registrar']] as $actor) {
            $this->actingAs($actor)->withSession($this->activeSession())
                ->get('/changes/'.$requestId.'/evidence')
                ->assertStatus(423);
        }
        $this->actingAs($ctx['outsider'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')
            ->assertForbidden();

        // Review page shows the visible unscanned/quarantined state and no download link.
        $page = $this->actingAs($ctx['ph'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId);
        $page->assertOk();
        $page->assertSee('data-evidence-scan-state="unscanned"', false);
        $page->assertSeeText('Unscanned');
        $page->assertSeeText('Download blocked');
        $page->assertDontSee(route('changes.evidence.download', $requestId), false);

        // Upload screen also explains the quarantine default.
        $gradebook = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook');
        $gradebook->assertOk();
        $gradebook->assertSee('data-evidence-upload-note', false);
        $gradebook->assertSeeText('quarantined as unscanned');
    }

    public function test_fake_scanner_clean_marks_evidence_clean_and_allows_authorized_downloads(): void
    {
        config(['bakas.evidence.scan_command' => $this->scannerCommand('clean.php')]);
        $ctx = $this->buildScenario();
        $this->uploadEvidence($ctx['instructor'], $ctx['entryId']);
        $requestId = $this->requestIdFor($ctx['entryId']);

        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_category', 'EVIDENCE')
            ->where('event_name', 'EVIDENCE_SCAN_CLEAN')
            ->where('target_id', (string) $requestId)
            ->where('result', 'SUCCESS')
            ->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_QUARANTINED')->count());

        $page = $this->actingAs($ctx['ph'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId);
        $page->assertOk();
        $page->assertSee('data-evidence-scan-state="clean"', false);
        $page->assertSeeText('Scanned');
        $page->assertSeeText('clean');
        $page->assertSee(route('changes.evidence.download', $requestId), false);

        foreach ([$ctx['instructor'], $ctx['ph'], $ctx['registrar']] as $actor) {
            $this->actingAs($actor)->withSession($this->activeSession())
                ->get('/changes/'.$requestId.'/evidence')
                ->assertOk();
        }
        $this->actingAs($ctx['outsider'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')
            ->assertForbidden();

        $this->assertGreaterThanOrEqual(3, DB::table('audit_logs')->where('event_name', 'EVIDENCE_DOWNLOADED')->count());
    }

    public function test_fake_scanner_infected_or_broken_rejects_upload_before_persistence_and_never_claims_clean(): void
    {
        $ctx = $this->buildScenario();

        config(['bakas.evidence.scan_command' => $this->scannerCommand('infected.php')]);
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic infected evidence.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_file' => UploadedFile::fake()->create('infected.pdf', 20, 'application/pdf'),
            ])->assertSessionHasErrors('evidence_file');

        $this->assertSame(0, DB::table('grade_change_requests')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_SCAN_CLEAN')->count());
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_name', 'EVIDENCE_SCAN_REJECTED')
            ->where('result', 'FAILURE')
            ->where('details_json', 'like', '%infected%')
            ->count());

        config(['bakas.evidence.scan_command' => $this->scannerCommand('broken.php')]);
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$ctx['entryId'].'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic unavailable scanner evidence.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '95'],
                'evidence_file' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
            ])->assertSessionHasErrors('evidence_file');

        $this->assertSame(0, DB::table('grade_change_requests')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_SCAN_CLEAN')->count());
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_name', 'EVIDENCE_SCAN_REJECTED')
            ->where('result', 'FAILURE')
            ->where('details_json', 'like', '%scanner_unavailable%')
            ->count());
    }

    public function test_registrar_override_requires_reason_is_role_restricted_audited_and_unlocks_download(): void
    {
        config(['bakas.evidence.scan_command' => null]);
        $ctx = $this->buildScenario();
        $this->uploadEvidence($ctx['instructor'], $ctx['entryId']);
        $requestId = $this->requestIdFor($ctx['entryId']);

        $reason = 'Synthetic Registrar override: scanner host offline during intake.';

        // Non-Registrar cannot scan or override.
        foreach ([$ctx['instructor'], $ctx['ph']] as $actor) {
            $this->actingAs($actor)->withSession($this->activeSession())
                ->post('/changes/'.$requestId.'/evidence/override', ['reason' => $reason])
                ->assertForbidden();
            $this->actingAs($actor)->withSession($this->activeSession())
                ->post('/changes/'.$requestId.'/evidence/scan')
                ->assertForbidden();
        }

        // Reason required and cannot be blank.
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/evidence/override', ['reason' => '   '])
            ->assertSessionHasErrors('reason');
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/evidence/override', [])
            ->assertSessionHasErrors('reason');
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_OVERRIDE_RECORDED')->count());

        // Valid Registrar override is recorded and audited.
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/evidence/override', ['reason' => $reason])
            ->assertRedirect();

        $override = DB::table('audit_logs')
            ->where('event_category', 'EVIDENCE')
            ->where('event_name', 'EVIDENCE_OVERRIDE_RECORDED')
            ->where('target_type', 'grade_change_requests')
            ->where('target_id', (string) $requestId)
            ->where('result', 'SUCCESS')
            ->first();
        $this->assertNotNull($override);
        $this->assertSame((int) $ctx['registrar']->user_id, (int) $override->actor_user_id);
        $this->assertStringContainsString($reason, (string) $override->details_json);

        // Still never claims a clean scan.
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_SCAN_CLEAN')->count());

        // Override is visible and unlocks downloads for authorized reviewers.
        $page = $this->actingAs($ctx['ph'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId);
        $page->assertOk();
        $page->assertSeeText('Registrar override');
        $page->assertSeeText($reason);
        $page->assertSee(route('changes.evidence.download', $requestId), false);

        foreach ([$ctx['instructor'], $ctx['ph'], $ctx['registrar']] as $actor) {
            $this->actingAs($actor)->withSession($this->activeSession())
                ->get('/changes/'.$requestId.'/evidence')
                ->assertOk();
        }
        $this->actingAs($ctx['outsider'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')
            ->assertForbidden();
    }

    public function test_registrar_rescan_marks_clean_only_when_scanner_passes_and_never_claims_clean_on_failure(): void
    {
        config(['bakas.evidence.scan_command' => null]);
        $ctx = $this->buildScenario();
        $this->uploadEvidence($ctx['instructor'], $ctx['entryId']);
        $requestId = $this->requestIdFor($ctx['entryId']);

        // Scanner still disabled: rescan fails closed, no clean event, download stays blocked.
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/evidence/scan')
            ->assertSessionHasErrors('evidence');
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_SCAN_CLEAN')->count());
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')
            ->assertStatus(423);

        // Configured but broken scanner: rejected, still blocked and never claimed clean.
        config(['bakas.evidence.scan_command' => $this->scannerCommand('broken.php')]);
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/evidence/scan')
            ->assertSessionHasErrors('evidence');
        $this->assertSame(0, DB::table('audit_logs')->where('event_name', 'EVIDENCE_SCAN_CLEAN')->count());
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_name', 'EVIDENCE_SCAN_REJECTED')
            ->where('result', 'FAILURE')
            ->count());
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')
            ->assertStatus(423);

        // Clean scanner: rescan records CLEAN and unlocks download.
        config(['bakas.evidence.scan_command' => $this->scannerCommand('clean.php')]);
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->post('/changes/'.$requestId.'/evidence/scan')
            ->assertRedirect();
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_category', 'EVIDENCE')
            ->where('event_name', 'EVIDENCE_SCAN_CLEAN')
            ->where('target_id', (string) $requestId)
            ->where('result', 'SUCCESS')
            ->count());

        $page = $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId);
        $page->assertOk();
        $page->assertSee('data-evidence-scan-state="clean"', false);
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/changes/'.$requestId.'/evidence')
            ->assertOk();
    }
}
