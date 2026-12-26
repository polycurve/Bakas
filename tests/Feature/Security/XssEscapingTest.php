<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class XssEscapingTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeUser(string $role, array $attributes = []): User
    {
        $defaults = ['role_code' => $role];

        if ($role !== 'STUDENT' && ! array_key_exists('two_factor_confirmed_at', $attributes)) {
            $defaults['two_factor_confirmed_at'] = now('UTC');
        }

        return User::factory()->create(array_merge($defaults, $attributes));
    }

    private function makeSectionWithStudent(User $instructor, User $student, ?User $programHead = null): array
    {
        $suffix = substr(uniqid(), -7);
        $departmentId = (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'D'.$suffix,
            'department_name' => 'Synthetic Department',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
        $termId = (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix,
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $instructor->user_id,
        ]);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => 'S'.$suffix,
            'subject_title' => 'Synthetic Subject',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
        $sectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'SEC'.$suffix,
            'instructor_user_id' => $instructor->user_id,
            'program_head_user_id' => $programHead?->user_id,
            'college_dean_user_id' => null,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = (int) DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId,
            'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $instructor->user_id,
        ]);

        return ['department_id' => $departmentId, 'term_id' => $termId, 'subject_id' => $subjectId, 'section_id' => $sectionId, 'enrollment_id' => $enrollmentId];
    }

    private function makeSubmittedEntry(int $enrollmentId, User $instructor): int
    {
        return (int) DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'NUMERIC',
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
            'submitted_by' => $instructor->user_id,
            'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_admin_user_list_and_search_reflections_escape_html(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $namePayload = '<script>alert("admin-xss")</script>';
        $searchPayload = '"><script>alert("search-xss")</script>';
        $this->makeUser('STUDENT', ['display_name' => $namePayload]);

        $list = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users');
        $list->assertOk();
        $list->assertSee(e($namePayload), false);
        $list->assertDontSee($namePayload, false);

        $search = $this->actingAs($admin)->withSession($this->activeSession())
            ->get('/admin/users?q='.urlencode($searchPayload));
        $search->assertOk();
        $search->assertSee(e($searchPayload), false);
        $search->assertDontSee($searchPayload, false);
    }

    public function test_change_request_detail_escapes_reason_and_evidence(): void
    {
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT');
        $ids = $this->makeSectionWithStudent($instructor, $student, $programHead);
        $entryId = $this->makeSubmittedEntry($ids['enrollment_id'], $instructor);

        $reason = '<img src=x onerror=alert("reason-xss")>';
        $evidence = '<svg onload=alert("evidence-xss")>';

        $requestId = (int) DB::table('grade_change_requests')->insertGetId([
            'grade_entry_id' => $entryId,
            'requested_by' => $instructor->user_id,
            'requester_person_key' => $instructor->person_key,
            'route_type' => 'PRE_DEADLINE',
            'old_mark_type' => 'NUMERIC',
            'old_percentage_raw' => '89.00000000',
            'old_percentage_normalized' => '89.0',
            'old_grade' => '1.9',
            'proposed_mark_type' => 'NUMERIC',
            'proposed_percentage_raw' => '95.00000000',
            'proposed_percentage_normalized' => '95.0',
            'proposed_grade' => '1.4',
            'old_row_version' => DB::raw('CONVERT(BINARY(8), 0x0000000000000101)'),
            'reason_code' => 'OTHER',
            'reason_text' => $reason,
            'evidence_reference' => $evidence,
            'request_status' => 'PENDING',
            'requested_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $response = $this->actingAs($programHead)->withSession($this->activeSession())
            ->get('/changes/'.$requestId);

        $response->assertOk();
        $response->assertSee(e($reason), false);
        $response->assertDontSee($reason, false);
        $response->assertSee(e($evidence), false);
        $response->assertDontSee($evidence, false);
    }

    public function test_concern_message_and_registrar_slip_student_name_escape_html(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT');
        $ids = $this->makeSectionWithStudent($instructor, $student);

        $message = '<img src=x onerror=alert("concern-xss")>';
        $ticketId = (int) DB::table('grade_concern_tickets')->insertGetId([
            'enrollment_id' => $ids['enrollment_id'],
            'student_user_id' => $student->user_id,
            'category' => 'OTHER',
            'message' => $message,
            'ticket_status' => 'OPEN',
        ]);

        $concern = $this->actingAs($student)->withSession($this->activeSession())
            ->get('/concerns/'.$ticketId);
        $concern->assertOk();
        $concern->assertSee(e($message), false);
        $concern->assertDontSee($message, false);

        $slipStudent = $this->makeUser('STUDENT', ['display_name' => '<svg onload=alert("slip-xss")>']);
        DB::statement(
            "INSERT INTO dbo.grade_slips
                (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version,
                 verification_token_hash, slip_status, issued_by, issued_at_utc)
             VALUES (?, ?, 1, CONVERT(VARBINARY(MAX), ?), CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1',
                     CONVERT(BINARY(32), ?, 1), 'VALID', ?, SYSUTCDATETIME())",
            [
                $slipStudent->user_id,
                $ids['term_id'],
                '{}',
                '0x'.hash('sha256', 'snapshot-xss'),
                '0x'.hash('sha256', 'signature-xss'),
                '0x'.hash('sha256', 'token-xss'),
                $registrar->user_id,
            ]
        );

        $slips = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/slips');
        $slips->assertOk();
        $name = '<svg onload=alert("slip-xss")>';
        $slips->assertSee(e($name), false);
        $slips->assertDontSee($name, false);
    }
}
