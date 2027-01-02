<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Auth\AuthSession;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Regression coverage for Concerns Batch A quick wins:
 * 4 (TOTP space normalization), 5 (recovery-code acknowledge guard),
 * 12 (temp-password copy button), 19 (My Sections badge + grade-sheet state),
 * 13a (formula title/default name dedup + container tidy),
 * 1b (password strength meter copy/bar alignment),
 * 16/8/18b (explanatory copy), 11b (toolbar gaps + focus-ring headroom),
 * and 10 (Jump to palette copy + shortcuts list).
 */
class ConcernsBatchATest extends TestCase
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

    private function currentTotpCode(string $secret): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp($secret, (int) $google2fa->getTimestamp());
    }

    private function spacedCode(string $code): string
    {
        return substr($code, 0, 3).' '.substr($code, 3, 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingSession(User $user, string $stage, array $extra = []): array
    {
        $user = $user->fresh() ?? $user;

        return array_merge([
            'auth.pending' => [
                'user_id' => $user->user_id,
                'stage' => $stage,
                'expires_at' => time() + 600,
                'account_state' => [
                    'session_epoch' => (int) $user->session_epoch,
                    'is_active' => (bool) $user->is_active,
                    'must_change_password' => (bool) $user->must_change_password,
                    'role_code' => (string) $user->role_code,
                    'email' => (string) $user->email,
                    'student_number' => $user->student_number === null ? null : (string) $user->student_number,
                    'department_id' => $user->department_id === null ? null : (int) $user->department_id,
                    'two_factor_confirmed_at' => $user->getRawOriginal('two_factor_confirmed_at') === null
                        ? null
                        : (string) $user->getRawOriginal('two_factor_confirmed_at'),
                ],
            ],
        ], $extra);
    }

    /**
     * @return array{departmentId: int, termId: int, subjectId: int, sectionId: int, formulaId: int, enrollmentId: int, instructor: User, student: User}
     */
    private function makeSectionFixture(
        string $subjectCode = 'IT101',
        string $sectionCode = 'IT101-A',
        ?string $entryState = null,
        ?User $instructor = null,
        ?User $programHead = null,
        ?User $collegeDean = null,
    ): array {
        $instructor ??= $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT', [
            'display_name' => 'Maria Santos',
            'student_number' => '2026-'.strtoupper(substr(uniqid(), -6)),
        ]);
        $departmentId = (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'D'.substr(uniqid(), -7),
            'department_name' => 'Synthetic Department',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
        $termId = (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.substr(uniqid(), -7),
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $instructor->user_id,
        ]);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => $subjectCode,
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
            'section_code' => $sectionCode,
            'instructor_user_id' => $instructor->user_id,
            'program_head_user_id' => $programHead?->user_id,
            'college_dean_user_id' => $collegeDean?->user_id,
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
                ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100.00', 'weight_percent' => '100.00'],
            ],
        ];
        $formulaId = (int) DB::table('grade_formula_versions')->insertGetId([
            'section_id' => $sectionId,
            'version_no' => 1,
            'formula_name' => 'Default Formula',
            'definition_json' => json_encode($definition),
            'definition_hash' => DB::raw('CONVERT(BINARY(32), 0x'.str_repeat('55', 32).', 1)'),
            'created_by' => $instructor->user_id,
            'effective_at_utc' => '2026-08-17 00:00:00',
            'is_active' => 1,
        ]);

        if ($entryState !== null) {
            DB::table('grade_entries')->insert([
                'enrollment_id' => $enrollmentId,
                'formula_version_id' => $formulaId,
                'component_scores_json' => json_encode(['FINAL' => '89.0']),
                'percentage_raw' => '89.00000000',
                'percentage_normalized' => '89.0',
                'seait_grade' => '1.9',
                'entry_state' => $entryState,
                'mark_type' => 'NUMERIC',
            ]);
        }

        return compact('departmentId', 'termId', 'subjectId', 'sectionId', 'formulaId', 'enrollmentId', 'instructor', 'student');
    }

    public function test_totp_enrollment_confirm_accepts_spaced_code(): void
    {
        $user = $this->makeUser('INSTRUCTOR', ['two_factor_confirmed_at' => null]);
        $secret = 'JBSWY3DPEHPK3PXP';
        $code = $this->spacedCode($this->currentTotpCode($secret));

        $response = $this->withSession(
            $this->pendingSession($user, AuthSession::STAGE_FIRST_FACTOR_ENROLLMENT, [
                'auth.enrollment.secret' => $secret,
            ])
        )->post(route('security.first-factor-enrollment.confirm'), [
            'code' => $code,
        ]);

        $response->assertRedirect(route('security.first-factor-enrollment'));
        $response->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()?->two_factor_confirmed_at);
    }

    public function test_two_factor_challenge_accepts_spaced_code(): void
    {
        $secret = 'JBSWY3DPEHPK3PXP';
        $user = $this->makeUser('INSTRUCTOR', [
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now('UTC'),
        ]);
        $code = $this->spacedCode($this->currentTotpCode($secret));

        $response = $this->withSession(
            $this->pendingSession($user, AuthSession::STAGE_TWO_FACTOR_CHALLENGE)
        )->post(route('two-factor-challenge.store'), [
            'code' => $code,
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHasNoErrors();
    }

    public function test_student_profile_totp_confirm_accepts_spaced_code(): void
    {
        $student = $this->makeUser('STUDENT', ['two_factor_confirmed_at' => null]);
        $secret = 'JBSWY3DPEHPK3PXP';
        $code = $this->spacedCode($this->currentTotpCode($secret));

        $response = $this->actingAs($student)
            ->withSession(array_merge($this->activeSession(), [
                'totp_enrollment_secret' => $secret,
            ]))
            ->post(route('profile.security.totp.confirm'), [
                'code' => $code,
            ]);

        $response->assertRedirect(route('profile.security'));
        $response->assertSessionHasNoErrors();
        $this->assertNotNull($student->fresh()?->two_factor_confirmed_at);
    }

    public function test_grade_submission_accepts_spaced_totp_code(): void
    {
        $secret = 'JBSWY3DPEHPK3PXP';
        $instructor = $this->makeUser('INSTRUCTOR', [
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now('UTC'),
        ]);
        $fixture = $this->makeSectionFixture(entryState: 'DRAFT', instructor: $instructor);
        $code = $this->spacedCode($this->currentTotpCode($secret));

        $response = $this->actingAs($instructor)
            ->withSession($this->activeSession())
            ->post(route('instructor.sections.submit', $fixture['sectionId']), [
                'attestation' => 'I attest these grades are accurate.',
                'totp_code' => $code,
            ]);

        $response->assertRedirect(route('instructor.sections.gradebook', $fixture['sectionId']));
        $response->assertSessionHasNoErrors();
    }

    public function test_change_decision_accepts_spaced_totp_code(): void
    {
        $secret = 'JBSWY3DPEHPK3PXP';
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD', [
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now('UTC'),
        ]);
        $fixture = $this->makeSectionFixture(
            entryState: 'SUBMITTED',
            instructor: $instructor,
            programHead: $programHead,
        );
        DB::table('users')->where('user_id', $programHead->user_id)->update(['department_id' => $fixture['departmentId']]);

        $entryId = (int) DB::table('grade_entries')->where('enrollment_id', $fixture['enrollmentId'])->value('grade_entry_id');
        $this->actingAs($instructor)
            ->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'CLERICAL_ERROR',
                'reason_text' => 'Typo during draft entry.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '90'],
                'evidence_reference' => 'Synthetic evidence',
            ])->assertRedirect(route('instructor.sections.gradebook', $fixture['sectionId']));
        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->value('change_request_id');

        $code = $this->spacedCode($this->currentTotpCode($secret));

        $response = $this->actingAs($programHead)
            ->withSession($this->activeSession())
            ->post(route('changes.program-head-decision', $requestId), [
                'decision' => 'RECOMMEND',
                'decision_reason' => 'Evidence matches the corrected score.',
                'totp_code' => $code,
            ]);

        $response->assertRedirect(route('changes.show', $requestId));
        $response->assertSessionHasNoErrors();
    }

    public function test_totp_blade_inputs_allow_spaces_in_client_validation(): void
    {
        $files = [
            'views/auth/first-factor-enrollment.blade.php',
            'views/auth/two-factor-challenge.blade.php',
            'views/profile/security.blade.php',
            'views/changes/show.blade.php',
            'views/instructor/sections/submit.blade.php',
            'views/admin/users/show.blade.php',
        ];

        foreach ($files as $relative) {
            $content = (string) file_get_contents(resource_path($relative));
            $this->assertStringNotContainsString('pattern="[0-9]{6}"', $content, $relative);
            $this->assertStringNotContainsString('maxlength="6"', $content, $relative);
        }
    }

    public function test_recovery_code_acknowledge_page_renders_guard_without_hard_blocking_post(): void
    {
        $user = $this->makeUser('INSTRUCTOR', ['two_factor_confirmed_at' => now('UTC')]);
        $codes = ['AAAAA-BBBBB', 'CCCCC-DDDDD'];

        $page = $this->withSession(
            $this->pendingSession($user, AuthSession::STAGE_RECOVERY_ACKNOWLEDGE, [
                'auth.enrollment.recovery_codes' => $codes,
            ])
        )->get(route('security.first-factor-enrollment'));

        $page->assertOk();
        $page->assertSee('data-recovery-ack-form', false);
        $page->assertSee('data-recovery-ack-warning', false);
        $page->assertSee('data-recovery-ack-cancel', false);
        $page->assertSee('data-recovery-ack-override', false);
        $page->assertSeeText('Go back and save codes');
        $page->assertSeeText('I did save them');

        // JS guard must never hard-block users who saved codes manually or without JS.
        $submit = $this->withSession(
            $this->pendingSession($user, AuthSession::STAGE_RECOVERY_ACKNOWLEDGE, [
                'auth.enrollment.recovery_codes' => $codes,
            ])
        )->post(route('security.first-factor-enrollment.acknowledge'));

        $submit->assertRedirect(route('dashboard'));
    }

    public function test_admin_create_user_renders_temp_password_copy_button_and_keeps_field_order(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');

        $createPage = $this->actingAs($admin)
            ->withSession($this->activeSession())
            ->get(route('admin.users.create'));
        $createPage->assertOk();
        $createHtml = $createPage->getContent();
        $emailPos = strpos($createHtml, 'for="email"');
        $namePos = strpos($createHtml, 'for="display_name"');
        $this->assertNotFalse($emailPos);
        $this->assertNotFalse($namePos);
        $this->assertLessThan($namePos, $emailPos);

        $created = $this->actingAs($admin)
            ->withSession($this->activeSession())
            ->post(route('admin.users.store'), [
                'email' => 'copytest@bakas.test',
                'display_name' => 'Copy Test User',
                'role_code' => 'STUDENT',
                'student_number' => '2026-9999',
            ]);

        $created->assertOk();
        $created->assertSee('Temporary password (shown once)');
        $created->assertSee('data-copy-text', false);
        $created->assertSee('data-copy-feedback', false);
        $created->assertSeeText('Copy password');
        // Concern 8 copy clarification.
        $created->assertSeeText('your registered passkey');
    }

    public function test_instructor_my_sections_renders_status_badge_and_grade_sheet_state(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $this->makeSectionFixture('IT101', 'IT101-A', null, $instructor);
        $this->makeSectionFixture('IT102', 'IT102-A', 'DRAFT', $instructor);
        $this->makeSectionFixture('IT103', 'IT103-A', 'SUBMITTED', $instructor);

        $page = $this->actingAs($instructor)
            ->withSession($this->activeSession())
            ->get(route('instructor.sections.index'));

        $page->assertOk();
        $page->assertDontSee('<td>OPEN</td>', false);
        $page->assertSee('badge--success', false);
        $page->assertSeeText('Open');
        $page->assertSeeText('Grade sheet');
        $page->assertSeeText('Not started');
        $page->assertSeeText('In draft');
        $page->assertSeeText('Submitted (locked)');
        $page->assertSeeText('Section status is managed by the Registrar');

        $dashboard = $this->actingAs($instructor)
            ->withSession($this->activeSession())
            ->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSeeText('Section status is managed by the Registrar');
    }

    public function test_formula_page_deduplicates_subject_code_prefix_and_uses_panel_layout(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $fixture = $this->makeSectionFixture('IT101', 'IT101-A', null, $instructor);

        $page = $this->actingAs($instructor)
            ->withSession($this->activeSession())
            ->get(route('instructor.sections.formulas.index', $fixture['sectionId']));

        $page->assertOk();
        $page->assertSee('class="page-head"', false);
        $page->assertSee('class="panel"', false);
        $page->assertSeeText('Grade formula — IT101-A (');
        $page->assertDontSeeText('IT101 IT101-A');
        $page->assertSee('value="IT101-A Grade Formula"', false);
    }

    public function test_login_copy_notes_student_optional_totp(): void
    {
        $page = $this->get(route('login'));
        $page->assertOk();
        $page->assertSeeText('Students can optionally turn on two-factor authentication under Account security.');
    }

    public function test_program_head_views_explain_masked_student_references_and_other_roles_do_not(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $collegeDean = $this->makeUser('COLLEGE_DEAN');
        $fixture = $this->makeSectionFixture(
            entryState: 'SUBMITTED',
            instructor: $instructor,
            programHead: $programHead,
            collegeDean: $collegeDean,
        );
        DB::table('users')->where('user_id', $programHead->user_id)->update(['department_id' => $fixture['departmentId']]);
        DB::table('users')->where('user_id', $collegeDean->user_id)->update(['department_id' => $fixture['departmentId']]);

        $entryId = (int) DB::table('grade_entries')->where('enrollment_id', $fixture['enrollmentId'])->value('grade_entry_id');
        $this->actingAs($instructor)
            ->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'CLERICAL_ERROR',
                'reason_text' => 'Typo during draft entry.',
                'mark_type' => 'NUMERIC',
                'scores' => ['FINAL' => '90'],
                'evidence_reference' => 'Synthetic evidence',
            ])->assertRedirect(route('instructor.sections.gradebook', $fixture['sectionId']));
        $requestId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->value('change_request_id');

        $note = 'Student names and numbers are masked in Program Head views for privacy.';

        $phQueue = $this->actingAs($programHead)->withSession($this->activeSession())->get(route('changes.queues.program-head'));
        $phQueue->assertOk()->assertSeeText($note);

        $phShow = $this->actingAs($programHead)->withSession($this->activeSession())->get(route('changes.show', $requestId));
        $phShow->assertOk()->assertSeeText($note);

        $phDash = $this->actingAs($programHead)->withSession($this->activeSession())->get(route('dashboard'));
        $phDash->assertOk()->assertSeeText($note);

        $phSearch = $this->actingAs($programHead)->withSession($this->activeSession())->get('/dashboard?q=Maria');
        $phSearch->assertOk()->assertSeeText($note);

        $deanQueue = $this->actingAs($collegeDean)->withSession($this->activeSession())->get(route('changes.queues.college-dean'));
        $deanQueue->assertOk()->assertDontSeeText($note);
    }

    public function test_command_palette_clarifies_page_launcher_and_shows_shortcuts(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $page = $this->actingAs($instructor)->withSession($this->activeSession())->get(route('dashboard'));

        $page->assertOk();
        $page->assertSeeText('Jump to');
        $page->assertSee('Jump to a page or screen', false);
        $page->assertSeeText('No matching pages.');
        $page->assertSee('data-palette-shortcuts', false);
        $page->assertSeeText('Open or close Jump to');
        $page->assertSeeText('Move between pages');
        $page->assertSeeText('Open selected page');
        $page->assertSeeText('Close palette');
    }

    public function test_password_meter_and_css_spacing_updates_are_present(): void
    {
        $js = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertStringNotContainsString("label + ' — at least 15 characters met.'", $js);
        $this->assertStringContainsString('Meets the 15-character minimum', $js);
        $this->assertStringContainsString('initCopyButtons', $js);
        $this->assertStringContainsString('data-recovery-ack-form', $js);

        $partial = (string) file_get_contents(resource_path('views/partials/password-strength.blade.php'));
        $this->assertStringContainsString('Weak — At least 15 characters required.', $partial);

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.table-tools { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3);', $css);
        $this->assertStringContainsString('.page-head-actions { display: flex; flex-wrap: wrap; gap: var(--space-3);', $css);
        $this->assertStringContainsString('padding: 4px; margin: -4px;', $css);
    }
}
