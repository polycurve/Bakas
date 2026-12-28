<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Batch U-3 work-screen interaction hooks: gradebook grid/autosave, enhanced
 * registrar/admin tables, confirmation modal (no browser confirm), passkey
 * sheet progress, TOTP step indicator, password strength meter, toasts/live
 * regions and public status copy. Behavior and endpoints stay unchanged.
 */
class WorkScreensUxTest extends TestCase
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

    private function makeDepartment(): int
    {
        return (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'D'.substr(uniqid(), -7),
            'department_name' => 'Synthetic Department',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
    }

    private function makeTerm(User $creator): int
    {
        return (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.substr(uniqid(), -7),
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $creator->user_id,
        ]);
    }

    /**
     * @return array{instructor: User, student: User, sectionId: int, enrollmentId: int, formulaId: int}
     */
    private function gradebookFixture(): array
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT', ['display_name' => 'Grid Student', 'student_number' => 'GRID-001']);
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => 'GRID101',
            'subject_title' => 'Grid Subject',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
        $sectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'GRID-A',
            'instructor_user_id' => $instructor->user_id,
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
        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'version' => 1,
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'OUTPUTS', 'label' => 'Outputs', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'EXAMS', 'label' => 'Exams', 'maximum_score' => '100.00', 'weight_percent' => '40.00'],
            ],
        ];
        $formulaId = (int) DB::table('grade_formula_versions')->insertGetId([
            'section_id' => $sectionId,
            'version_no' => 1,
            'formula_name' => 'Synthetic 30/30/40',
            'definition_json' => json_encode($definition),
            'definition_hash' => DB::raw('CONVERT(BINARY(32), 0x'.str_repeat('22', 32).', 1)'),
            'created_by' => $instructor->user_id,
            'effective_at_utc' => '2026-08-17 00:00:00',
            'is_active' => 1,
        ]);
        DB::table('grade_entries')->insert([
            'enrollment_id' => $enrollmentId,
            'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['QUIZZES' => '80', 'OUTPUTS' => '90', 'EXAMS' => '100']),
            'percentage_raw' => '91.00000000',
            'percentage_normalized' => '91.0',
            'seait_grade' => '1.7',
            'entry_state' => 'DRAFT',
            'mark_type' => 'NUMERIC',
        ]);

        return compact('instructor', 'student', 'sectionId', 'enrollmentId', 'formulaId');
    }

    public function test_gradebook_grid_markup_has_sticky_columns_formula_chip_completeness_autosave_and_preview_hooks(): void
    {
        $ctx = $this->gradebookFixture();

        $response = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook');

        $response->assertOk();
        $content = $response->getContent();

        foreach ([
            'data-gradebook-grid',
            'class="gradebook-table"',
            'data-formula-summary',
            'Synthetic 30/30/40',
            'data-completeness-meter',
            'Completeness',
            'data-autosave-indicator',
            'data-gradebook-row',
            'data-gradebook-form',
            'data-score-input',
            'data-component="QUIZZES"',
            'data-component="OUTPUTS"',
            'data-component="EXAMS"',
            'data-component-subtotal',
            'data-preview-normalized',
            'data-preview-grade',
            'data-cell-error',
            'data-mark-type',
            'data-gradebook-config',
            'Grid Student',
            '91.0',
            '1.7',
            route('instructor.grade-entries.update', DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->value('grade_entry_id')),
        ] as $needle) {
            $this->assertStringContainsString($needle, $content, $needle);
        }

        // Existing submit-separation invariants stay intact.
        $response->assertSeeText('Review and submit grade sheet');
        $response->assertDontSee('name="attestation"', false);
        $response->assertDontSee('name="totp_code"', false);

        $js = (string) file_get_contents(resource_path('js/gradebook.js'));
        foreach ([
            'data-gradebook-grid',
            'data-gradebook-form',
            'data-autosave-indicator',
            'data-cell-error',
            'data-preview-normalized',
            'data-preview-grade',
            'data-component-subtotal',
            'Saving…',
            'Saved ',
            'beforeunload',
            'fetch(',
            'ArrowDown',
            'ArrowUp',
            'ArrowLeft',
            'ArrowRight',
            'Enter',
            'setCustomValidity',
        ] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }
    }

    public function test_registrar_and_admin_lists_expose_client_side_table_tool_hooks_and_mobile_card_labels(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $tableStudent = $this->makeUser('STUDENT', ['display_name' => 'Table Row Student']);

        $adminPage = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users');
        $adminPage->assertOk();
        foreach (['data-table-enhance', 'data-table-tools', 'data-table-filter', 'data-table-density', 'data-table-page-size', 'data-table-count', 'data-sort-key'] as $hook) {
            $this->assertStringContainsString($hook, $adminPage->getContent(), 'admin '.$hook);
        }

        $registrar = $this->makeUser('REGISTRAR');
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'TBL101', 'subject_title' => 'Table Subject',
            'units' => 3, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId,
            'section_code' => 'TBL-A', 'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $registrar->user_id,
        ]);

        // One enrollment so the roster table (and its tools) renders; the
        // zero-row empty-state is covered by DesignPolishAuditFixTest.
        DB::table('enrollments')->insert([
            'section_id' => $sectionId, 'student_user_id' => $tableStudent->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $registrar->user_id,
        ]);

        DB::select(
            "INSERT INTO dbo.grade_slips
                (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version,
                 verification_token_hash, slip_status, issued_by, issued_at_utc)
             OUTPUT INSERTED.grade_slip_id AS grade_slip_id
             VALUES (?, ?, 1, CONVERT(VARBINARY(MAX), ?), CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1',
                     CONVERT(BINARY(32), ?, 1), 'VALID', ?, SYSUTCDATETIME())",
            [
                $tableStudent->user_id,
                $termId,
                '{}',
                '0x'.hash('sha256', 'snapshot-'.uniqid('', true)),
                '0x'.hash('sha256', 'signature-'.uniqid('', true)),
                '0x'.hash('sha256', 'token-'.uniqid('', true)),
                $registrar->user_id,
            ]
        );

        foreach ([
            '/registrar/departments',
            '/registrar/terms',
            '/registrar/subjects',
            '/registrar/sections',
            '/registrar/sections/'.$sectionId.'/enrollments',
            '/registrar/slips',
        ] as $path) {
            $page = $this->actingAs($registrar)->withSession($this->activeSession())->get($path);
            $page->assertOk();
            $this->assertStringContainsString('data-table-enhance', $page->getContent(), $path);
            $this->assertStringContainsString('data-table-filter', $page->getContent(), $path);
        }

        $js = (string) file_get_contents(resource_path('js/app.js'));
        foreach (['data-table-enhance', 'data-table-filter', 'data-table-density', 'data-table-page-size', 'data-table-count', 'data-label', 'table-compact'] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('data-label', $css);
        $this->assertStringContainsString('.table-tools', $css);
        $this->assertStringContainsString('.table-compact', $css);
    }

    public function test_destructive_forms_use_confirmation_modal_naming_the_record_instead_of_browser_confirm(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR', ['display_name' => 'Target Account']);
        $target = $this->makeUser('STUDENT', ['display_name' => 'Synthetic Target', 'email' => 'target@example.test']);

        $adminPage = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users/'.$target->user_id);
        $adminPage->assertOk();
        foreach (['data-confirm-dialog', 'role="alertdialog"', 'aria-modal="true"', 'data-confirm-message', 'data-confirm-record', 'data-confirm-accept', 'data-confirm-cancel'] as $needle) {
            $this->assertStringContainsString($needle, $adminPage->getContent(), $needle);
        }
        $adminPage->assertSee('data-confirm-record="User: Synthetic Target (target@example.test)"', false);
        $adminPage->assertSee('data-confirm="Reset MFA for this user?', false);

        $js = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertStringNotContainsString('window.confirm(', $js);
        foreach (['data-confirm-dialog', 'data-confirm-record', 'data-confirm-accept', 'data-confirm-cancel', 'alertdialog', 'data-confirm-bypass', 'Escape'] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }
    }

    public function test_passkey_step_up_sheet_shows_progress_steps_and_states(): void
    {
        $registrar = $this->makeUser('REGISTRAR');

        $page = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/slips');
        $page->assertOk();
        $content = $page->getContent();

        foreach ([
            'data-passkey-step-up-container',
            'data-passkey-sheet',
            'data-passkey-steps',
            'aria-current="step"',
            'data-passkey-progress-state',
            'data-passkey-skeleton',
            'data-passkey-step-up',
            'Verify passkey',
        ] as $needle) {
            $this->assertStringContainsString($needle, $content, $needle);
        }

        $script = (string) file_get_contents(public_path('js/passkey-ceremony.js'));
        foreach (['data-passkey-progress-state', 'data-passkey-skeleton', 'waiting', 'verifying', 'complete'] as $hook) {
            $this->assertStringContainsString($hook, $script, $hook);
        }
        $this->assertStringNotContainsString('Fake credential', $script);
    }

    public function test_totp_enrollment_has_step_indicator_and_password_forms_have_strength_meter(): void
    {
        $staff = $this->makeUser('INSTRUCTOR', [
            'email' => 'meter.staff@example.test',
            'password' => Hash::make('password'),
            'two_factor_confirmed_at' => null,
            'must_change_password' => false,
        ]);

        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])
            ->assertRedirect(route('security.first-factor-enrollment'));

        $enrollment = $this->get('/security/first-factor-enrollment');
        $enrollment->assertOk();
        foreach (['data-step-indicator', 'aria-current="step"', 'Step 2 of 3', 'Confirm code', 'Save recovery codes'] as $needle) {
            $this->assertStringContainsString($needle, $enrollment->getContent(), $needle);
        }

        $this->post('/logout');

        $reset = $this->get('/password/reset?token=synthetic-token&email=student@example.test');
        $reset->assertOk();
        $reset->assertSee('data-password-strength', false);
        $reset->assertSee('data-password-strength-input', false);
        $reset->assertSee('minlength="15"', false);

        $student = $this->makeUser('STUDENT');
        $profile = $this->actingAs($student)->withSession($this->activeSession())->get('/profile/security');
        $profile->assertOk();
        $profile->assertSee('data-password-strength', false);
        $profile->assertSee('data-password-strength-input', false);

        $js = (string) file_get_contents(resource_path('js/app.js'));
        foreach (['data-password-strength', 'data-password-strength-input', 'At least 15 characters', 'Weak', 'Strong'] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }
    }

    public function test_landing_and_public_verify_explain_statuses_in_plain_language_without_invented_policy(): void
    {
        $landing = $this->get('/');
        $landing->assertOk();
        foreach (['data-status-guide', 'Valid', 'Superseded', 'Revoked', 'Invalid', 'What each slip status means'] as $needle) {
            $landing->assertSee($needle);
        }
        $landing->assertDontSeeText('GWA');
        $landing->assertDontSeeText('honors');
        $landing->assertDontSeeText('rounding');

        $invalid = $this->get('/slips/verify/'.str_repeat('b', 64));
        $invalid->assertOk();
        $invalid->assertSee('data-status-meaning', false);
        $invalid->assertSeeText('This code does not match a grade slip issued by BAKAS.');
        $invalid->assertDontSeeText('GWA');
        $invalid->assertDontSeeText('honors');
    }

    public function test_toasts_live_regions_and_button_loading_double_submit_guard_are_present(): void
    {
        $student = $this->makeUser('STUDENT');
        $response = $this->actingAs($student)->withSession($this->activeSession())
            ->withSession(['status' => 'Synthetic success message.'])
            ->get('/dashboard');
        $response->assertOk();
        $response->assertSee('data-toast-region', false);
        $response->assertSee('aria-live="polite"', false);
        $response->assertSee('role="status"', false);
        $response->assertSeeText('Synthetic success message.');

        $errors = $this->actingAs($student)->withSession($this->activeSession())
            ->from('/dashboard')
            ->followingRedirects()
            ->post('/logout');
        $errors->assertOk();

        $js = (string) file_get_contents(resource_path('js/app.js'));
        foreach (['data-toast-region', 'data-loading', 'aria-busy', 'submitter', 'data-confirm-dialog'] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }
        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach (['.toast-region', '.skeleton', '.confirm-dialog', '.passkey-sheet', '.step-indicator', '.password-strength', '.gradebook-table'] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }
}
