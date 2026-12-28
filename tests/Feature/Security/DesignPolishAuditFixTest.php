<?php

namespace Tests\Feature\Security;

use App\Mail\NotificationEmail;
use App\Models\User;
use App\Support\Ui\NumberFormat;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * V-Series re-audit fixes (F1-F5): submit-review number formatting, humanized
 * notification email timestamp, completed .page-head coverage, empty-state
 * cards for zero-row registrar tables, and the NumberFormat::weight null guard.
 * Presentation only.
 */
class DesignPolishAuditFixTest extends TestCase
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

    /**
     * @return array{instructor: User, registrar: User, student: User, sectionId: int}
     */
    private function sectionFixture(): array
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $registrar = $this->makeUser('REGISTRAR');
        $student = $this->makeUser('STUDENT', ['display_name' => 'Audit Student', 'student_number' => 'AUD-001']);
        $departmentId = (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'AUD-DEPT', 'department_name' => 'Synthetic Department', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'AUD-TERM', 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $registrar->user_id,
        ]);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'AUD101', 'subject_title' => 'Audit Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'AUD-1A',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $registrar->user_id,
        ]);
        $enrollmentId = (int) DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $registrar->user_id,
        ]);
        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'version' => 1,
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100.00', 'weight_percent' => '100.00'],
            ],
        ];
        $formulaId = (int) DB::table('grade_formula_versions')->insertGetId([
            'section_id' => $sectionId, 'version_no' => 1, 'formula_name' => 'Audit Formula',
            'definition_json' => json_encode($definition),
            'definition_hash' => DB::raw('CONVERT(BINARY(32), 0x'.str_repeat('44', 32).', 1)'),
            'created_by' => $instructor->user_id,
            'effective_at_utc' => '2026-08-17 00:00:00',
            'is_active' => 1,
        ]);
        DB::table('grade_entries')->insert([
            'enrollment_id' => $enrollmentId,
            'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89.04']),
            'percentage_raw' => '89.04000000',
            'percentage_normalized' => '89.04',
            'seait_grade' => '1.90',
            'entry_state' => 'DRAFT',
            'mark_type' => 'NUMERIC',
        ]);

        return compact('instructor', 'registrar', 'student', 'sectionId');
    }

    public function test_submit_review_roster_uses_number_format_and_weight_null_guard(): void
    {
        $this->assertSame('—', NumberFormat::weight(null));
        $this->assertSame('30.00%', NumberFormat::weight('30'));

        $source = (string) file_get_contents(resource_path('views/instructor/sections/submit.blade.php'));
        $this->assertStringContainsString('NumberFormat::normalizedPercent($row->percentage_normalized)', $source);
        $this->assertStringContainsString('NumberFormat::grade($row->seait_grade)', $source);
        $this->assertStringNotContainsString("{{ \$row->percentage_normalized ?? '—' }}", $source);
        $this->assertStringNotContainsString("{{ \$row->seait_grade ?? '—' }}", $source);

        $ctx = $this->sectionFixture();
        $page = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/submit');
        $page->assertOk();
        $page->assertSee('>89.0</td>', false);
        $page->assertSee('>1.9</td>', false);
        $page->assertDontSeeText('89.04');
        $page->assertDontSeeText('1.90');
    }

    public function test_notification_email_uses_human_date_with_philippine_time_label(): void
    {
        $source = (string) file_get_contents(resource_path('views/notifications/email.blade.php'));
        $this->assertStringContainsString('HumanDate::format($occurredAtUtc)', $source);
        $this->assertStringContainsString('Philippine Time', $source);
        $this->assertStringNotContainsString('Occurred (UTC): {{ $occurredAtUtc }}', $source);

        $html = (new NotificationEmail(
            'Synthetic title',
            'Synthetic detail',
            'http://127.0.0.1:8128/notifications',
            '2027-01-11 02:58:00'
        ))->render();

        $this->assertStringContainsString('Jan 11, 2027, 10:58 AM', $html);
        $this->assertStringContainsString('Philippine Time', $html);
        $this->assertStringNotContainsString('2027-01-11 02:58:00', $html);
        $this->assertStringNotContainsString('Occurred (UTC)', $html);
    }

    public function test_page_head_pattern_covers_remaining_screens(): void
    {
        foreach ([
            'instructor/sections/gradebook.blade.php',
            'instructor/sections/submit.blade.php',
            'ledger/verify.blade.php',
            'notifications/index.blade.php',
            'tracker/index.blade.php',
            'tracker/student.blade.php',
            'registrar/sections/enrollments.blade.php',
            'student/grades/history.blade.php',
            'admin/users/show.blade.php',
            'profile/security.blade.php',
        ] as $view) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('page-head', $source, $view.' must use .page-head');
            $this->assertStringContainsString('page-subtitle', $source, $view.' must include .page-subtitle');
        }

        $student = $this->makeUser('STUDENT');
        $this->actingAs($student)->withSession($this->activeSession())->get('/notifications')
            ->assertOk()
            ->assertSee('class="page-head"', false)
            ->assertSee('class="page-subtitle"', false);
        $this->post('/logout');

        $ctx = $this->sectionFixture();
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/registrar/sections/'.$ctx['sectionId'].'/enrollments')
            ->assertOk()
            ->assertSee('class="page-head"', false)
            ->assertSee('class="page-subtitle"', false);
    }

    public function test_zero_row_registrar_tables_render_empty_state_cards(): void
    {
        $registrar = $this->makeUser('REGISTRAR');

        foreach ([
            '/registrar/departments' => 'No departments yet.',
            '/registrar/terms' => 'No academic terms yet.',
            '/registrar/subjects' => 'No subjects yet.',
            '/registrar/sections' => 'No class sections yet.',
        ] as $path => $title) {
            $page = $this->actingAs($registrar)->withSession($this->activeSession())->get($path);
            $page->assertOk();
            $page->assertSee('class="empty-state"', false);
            $page->assertSeeText($title);
        }

        $ctx = $this->sectionFixture();

        // A second section with no enrollments exercises the roster empty state.
        $emptySectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => DB::table('academic_terms')->value('term_id'),
            'subject_id' => DB::table('subjects')->value('subject_id'),
            'department_id' => DB::table('academic_departments')->value('department_id'),
            'section_code' => 'AUD-EMPTY',
            'instructor_user_id' => $ctx['instructor']->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $registrar->user_id,
        ]);
        $roster = $this->actingAs($registrar)->withSession($this->activeSession())
            ->get('/registrar/sections/'.$emptySectionId.'/enrollments');
        $roster->assertOk();
        $roster->assertSee('class="empty-state"', false);
        $roster->assertSeeText('No students on the roster yet.');
        foreach ([
            'registrar/departments/index.blade.php' => '$departments->isEmpty()',
            'registrar/terms/index.blade.php' => '$terms->isEmpty()',
            'registrar/subjects/index.blade.php' => '$subjects->isEmpty()',
            'registrar/sections/index.blade.php' => '$sections->isEmpty()',
            'registrar/sections/enrollments.blade.php' => '$enrollments->isEmpty()',
        ] as $view => $needle) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString($needle, $source, $view.' must gate its table on emptiness');
            $this->assertStringContainsString('empty-state', $source, $view.' must render an empty-state card');
        }
    }
}
