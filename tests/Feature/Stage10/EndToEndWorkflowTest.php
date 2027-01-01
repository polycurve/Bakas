<?php

namespace Tests\Feature\Stage10;

use App\Models\User;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Ledger\LedgerVerifier;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Stage 10 UAT drill: one continuous synthetic academic-term lifecycle driven
 * through the HTTP routes from a fresh migrated database.
 */
class EndToEndWorkflowTest extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
            'bakas.slips.active_key_version' => 'v1',
            'bakas.slips.keys' => ['v1' => str_repeat('cd', 32)],
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);
        $step = (int) $google2fa->getTimestamp();

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, $step);
    }

    private function makeStaff(string $role): User
    {
        $user = User::factory()->create(['role_code' => $role]);

        if ($role !== 'STUDENT') {
            $user->forceFill([
                'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        return $user;
    }

    public function test_full_term_lifecycle_from_structure_to_verified_slip(): void
    {
        $suffix = substr(uniqid(), -6);
        $registrar = $this->makeStaff('REGISTRAR');
        $instructor = $this->makeStaff('INSTRUCTOR');
        $programHead = $this->makeStaff('PROGRAM_HEAD');
        $dean = $this->makeStaff('COLLEGE_DEAN');
        $auditor = $this->makeStaff('AUDITOR');
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'student_number' => 'SYN-'.$suffix,
        ]);

        // 1. Registrar builds the academic structure and enrolls the student.
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/departments', [
                'department_code' => 'ICT'.$suffix,
                'department_name' => 'Synthetic ICT Department',
                'college_name' => 'Synthetic College',
                'is_active' => 1,
            ])->assertRedirect(route('registrar.departments.index'));

        $departmentId = (int) DB::table('academic_departments')->where('department_code', 'ICT'.$suffix)->value('department_id');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/terms', [
                'term_code' => 'T'.$suffix,
                'academic_year' => '2026-2027',
                'semester_name' => 'First Semester',
                'starts_on' => '2026-08-17',
                'ends_on' => '2026-12-18',
                'term_status' => 'ACTIVE',
            ])->assertRedirect(route('registrar.terms.index'));

        $termId = (int) DB::table('academic_terms')->where('term_code', 'T'.$suffix)->value('term_id');

        $subjectCode = 'IT'.$suffix;

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/subjects', [
                'department_id' => $departmentId,
                'subject_code' => $subjectCode,
                'subject_title' => 'Synthetic Capstone Subject',
                'units' => 3,
                'is_academic' => 1,
                'includes_in_gwa' => 1,
                'is_active' => 1,
            ])->assertRedirect(route('registrar.subjects.index'));

        $subjectId = (int) DB::table('subjects')->where('subject_code', $subjectCode)->value('subject_id');

        $submissionDeadline = now('UTC')->addDays(30);

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/sections', [
                'term_id' => $termId,
                'subject_id' => $subjectId,
                'department_id' => $departmentId,
                'section_code' => 'SEC'.$suffix,
                'instructor_user_id' => $instructor->user_id,
                'program_head_user_id' => $programHead->user_id,
                'college_dean_user_id' => $dean->user_id,
                'grade_submission_deadline_utc' => $submissionDeadline->format('Y-m-d H:i:s'),
                'late_change_cutoff_utc' => $submissionDeadline->copy()->addDays(14)->format('Y-m-d H:i:s'),
                'section_status' => 'OPEN',
            ])->assertRedirect(route('registrar.sections.index'));

        $sectionId = (int) DB::table('class_sections')->where('section_code', 'SEC'.$suffix)->value('section_id');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/sections/'.$sectionId.'/enrollments', [
                'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED',
            ])->assertRedirect(route('registrar.sections.enrollments', $sectionId));

        $enrollmentId = (int) DB::table('enrollments')
            ->where('section_id', $sectionId)
            ->where('student_user_id', $student->user_id)
            ->value('enrollment_id');

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/sections/'.$sectionId.'/enrollments')
            ->assertOk()
            ->assertSee($student->student_number);

        // 2. Instructor creates a formula version and saves a draft grade.
        $definitionJson = (string) json_encode([
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'components' => [
                ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100', 'weight_percent' => '30.00'],
                ['code' => 'OUTPUTS', 'label' => 'Outputs', 'maximum_score' => '100', 'weight_percent' => '30.00'],
                ['code' => 'EXAMS', 'label' => 'Exams', 'maximum_score' => '100', 'weight_percent' => '40.00'],
            ],
        ]);

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/instructor/sections/'.$sectionId.'/formulas', [
                'formula_name' => 'Synthetic 30/30/40',
                'definition_json' => $definitionJson,
            ])->assertRedirect(route('instructor.sections.formulas.index', $sectionId));

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->put('/instructor/sections/'.$sectionId.'/enrollments/'.$enrollmentId.'/grade-draft', [
                'mark_type' => 'NUMERIC',
                'scores' => ['QUIZZES' => '89', 'OUTPUTS' => '89', 'EXAMS' => '89'],
            ])->assertRedirect(route('instructor.sections.gradebook', $sectionId));

        $entry = DB::table('grade_entries')->where('enrollment_id', $enrollmentId)->first();
        $this->assertNotNull($entry);
        $this->assertSame('DRAFT', $entry->entry_state);
        $this->assertSame('89.00000000', (string) $entry->percentage_raw);
        $this->assertSame('89.0', (string) $entry->percentage_normalized);
        $this->assertSame('1.9', (string) $entry->seait_grade);
        $entryId = (int) $entry->grade_entry_id;

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->get('/instructor/sections/'.$sectionId.'/gradebook')
            ->assertOk()
            ->assertSee('1.9');

        // 3. Instructor submits the sheet with attestation + fresh TOTP -> ledger event.
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/instructor/sections/'.$sectionId.'/submit', [
                'attestation' => 'I certify this synthetic grade sheet is accurate.',
                'totp_code' => $this->totpCode(),
            ])->assertRedirect(route('instructor.sections.gradebook', $sectionId));

        $this->assertSame('SUBMITTED', DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('entry_state'));
        $this->assertSame(1, DB::table('grade_ledger')->where('event_type', 'GRADE_SUBMITTED')->count());

        $firstChain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($firstChain['valid'], implode(' | ', $firstChain['errors']));

        // 4. Student sees the posted grade and opens a concern; instructor resolves it
        //    without mutating the grade.
        $this->actingAs($student)->withSession($this->activeSession())
            ->get('/student/grades')
            ->assertOk()
            ->assertSee($subjectCode)
            ->assertSee('1.9');

        $this->actingAs($student)->withSession($this->activeSession())
            ->post('/student/enrollments/'.$enrollmentId.'/concerns', [
                'category' => 'GRADE_QUERY',
                'message' => 'Synthetic question about the posted grade.',
            ])->assertRedirect(route('student.concerns.index'));

        $ticketId = (int) DB::table('grade_concern_tickets')->where('student_user_id', $student->user_id)->value('ticket_id');

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->get('/concerns/'.$ticketId)
            ->assertOk();

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, [
                'ticket_status' => 'IN_REVIEW',
                'staff_response' => 'Reviewing the reported grade.',
            ])->assertRedirect(route('concerns.show', $ticketId));

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, [
                'ticket_status' => 'RESOLVED',
                'staff_response' => 'Reviewed the computation; the posted grade stands.',
            ])->assertRedirect(route('concerns.show', $ticketId));

        $this->assertSame('RESOLVED', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('percentage_raw'));

        // 5. Instructor requests a correction with private evidence upload.
        $evidence = UploadedFile::fake()->create('marking-sheet.pdf', 20, 'application/pdf');

        $this->actingAs($instructor)->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic correction after rechecking the exam sheet.',
                'mark_type' => 'NUMERIC',
                'scores' => ['QUIZZES' => '95', 'OUTPUTS' => '95', 'EXAMS' => '95'],
                'evidence_file' => $evidence,
            ])->assertRedirect(route('instructor.sections.gradebook', $sectionId));

        $changeRequest = DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->first();
        $this->assertNotNull($changeRequest);
        $this->assertSame('PRE_DEADLINE', $changeRequest->route_type);
        $this->assertSame('PENDING', $changeRequest->request_status);
        $this->assertSame('1.9', (string) $changeRequest->old_grade);
        $this->assertSame('1.4', (string) $changeRequest->proposed_grade);
        $this->assertMatchesRegularExpression('/^ev1:[0-9a-f\-]{36}\.pdf:[0-9a-f]{64}$/', (string) $changeRequest->evidence_reference);

        $changeRequestId = (int) $changeRequest->change_request_id;
        $evidenceFileName = explode(':', (string) $changeRequest->evidence_reference)[1];

        // Batch E-2: unscanned uploads are quarantined (download blocked 423)
        // until the Registrar records a reasoned override.
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->get('/changes/'.$changeRequestId.'/evidence')->assertStatus(423);
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event_name', 'EVIDENCE_QUARANTINED')
            ->where('target_id', (string) $changeRequestId)
            ->count());

        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/changes/'.$changeRequestId.'/evidence/override', [
                'reason' => 'Synthetic end-to-end Registrar evidence override.',
            ])->assertRedirect();

        // Authorized evidence download works for the requester and the Registrar after override.
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->get('/changes/'.$changeRequestId.'/evidence')->assertOk();
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/changes/'.$changeRequestId.'/evidence')->assertOk();

        // 6. Program Head recommends and College Dean approves, each with fresh TOTP.
        $this->actingAs($programHead)->withSession($this->activeSession())
            ->get('/changes/queues/program-head')->assertOk();

        $this->actingAs($programHead)->withSession($this->activeSession())
            ->post('/changes/'.$changeRequestId.'/program-head-decision', [
                'decision' => 'RECOMMEND',
                'decision_reason' => 'Synthetic recommendation after review.',
                'totp_code' => $this->totpCode(),
            ])->assertRedirect(route('changes.show', $changeRequestId));

        $this->assertSame('RECOMMENDED', DB::table('grade_change_requests')->where('change_request_id', $changeRequestId)->value('request_status'));

        $this->actingAs($dean)->withSession($this->activeSession())
            ->get('/changes/queues/college-dean')->assertOk();

        $this->actingAs($dean)->withSession($this->activeSession())
            ->post('/changes/'.$changeRequestId.'/college-dean-decision', [
                'decision' => 'APPROVE',
                'decision_reason' => 'Synthetic approval after review.',
                'totp_code' => $this->totpCode(),
            ])->assertRedirect(route('changes.show', $changeRequestId));

        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $changeRequestId)->value('request_status'));

        // 7. Registrar application: blocked without step-up, succeeds with one-use marker.
        $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/changes/'.$changeRequestId.'/apply')
            ->assertSessionHasErrors('passkey');

        $this->assertSame('APPROVED', DB::table('grade_change_requests')->where('change_request_id', $changeRequestId)->value('request_status'));

        $stepUpSession = $this->activeSession() + [
            'passkey.step_up' => [
                'action' => PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE,
                'target_id' => (string) $changeRequestId,
                'nonce' => 'synthetic-drill-nonce',
                'user_id' => $registrar->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ];

        $this->actingAs($registrar)->withSession($stepUpSession)
            ->post('/changes/'.$changeRequestId.'/apply')
            ->assertRedirect(route('registrar.changes.approved'));

        $this->assertSame('APPLIED', DB::table('grade_change_requests')->where('change_request_id', $changeRequestId)->value('request_status'));

        $applied = DB::table('grade_entries')->where('grade_entry_id', $entryId)->first();
        $this->assertSame('95.00000000', (string) $applied->percentage_raw);
        $this->assertSame('95.0', (string) $applied->percentage_normalized);
        $this->assertSame('1.4', (string) $applied->seait_grade);

        $chain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($chain['valid'], implode(' | ', $chain['errors']));
        $this->assertSame(3, $chain['events_checked']); // SUBMITTED + APPROVED + APPLIED

        $reconciliation = app(LedgerVerifier::class)->reconcileCurrentGrades();
        $this->assertSame([], $reconciliation['mismatches']);

        // Student history shows all ledger events for the corrected entry.
        $this->actingAs($student)->withSession($this->activeSession())
            ->get('/student/grades/'.$entryId.'/history')
            ->assertOk()
            ->assertSeeText('Grade submitted')
            ->assertSeeText('Grade change approved')
            ->assertSeeText('Grade change applied');

        // 8. Registrar issues a slip (HTTP PDF stream) and a token-bearing slip for
        //    public minimal-disclosure verification.
        $pdfResponse = $this->actingAs($registrar)->withSession($this->activeSession())
            ->post('/registrar/students/'.$student->user_id.'/terms/'.$termId.'/slips');
        $pdfResponse->assertOk();
        $this->assertSame('application/pdf', $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());

        $issued = app(SlipService::class)->issue($registrar, $student->user_id, $termId);
        $this->assertStringContainsString('/slips/verify/'.$issued['token'], $issued['verify_url']);

        $this->get('/slips/verify/'.$issued['token'])
            ->assertOk()
            ->assertSee('Valid');

        $this->post('/slips/verify/'.$issued['token'].'/compare', ['printed' => $subjectCode.' 1.4'])
            ->assertSessionHas('compare_result', 'Match');
        $this->post('/slips/verify/'.$issued['token'].'/compare', ['printed' => $subjectCode.' 1.9'])
            ->assertSessionHas('compare_result', 'No match');

        $studentYourSlips = $this->actingAs($student)->withSession($this->activeSession())
            ->get('/student/slips');
        $studentYourSlips->assertOk();

        // 9. Auditor verifies the ledger and reads the redacted security event view.
        $this->actingAs($auditor)->withSession($this->activeSession())
            ->get('/auditor/ledger/verify')
            ->assertOk()
            ->assertSee('Chain valid');

        $this->actingAs($auditor)->withSession($this->activeSession())
            ->get('/auditor/security-events')
            ->assertOk();

        // Final chain still valid across all events.
        $finalChain = app(LedgerVerifier::class)->verifyChain();
        $this->assertTrue($finalChain['valid'], implode(' | ', $finalChain['errors']));
        $this->assertGreaterThanOrEqual(5, $finalChain['events_checked']);

        Storage::disk('local')->delete('evidence/'.$evidenceFileName);
    }
}
