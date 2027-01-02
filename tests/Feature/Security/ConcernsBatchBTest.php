<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Auth\AuthSession;
use App\Support\Auth\TotpService;
use App\Support\Ui\NavigationCatalog;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Concerns Batch B: compact first-login auth screen, bulleted TOTP enrollment
 * instructions, zero prose em/en dashes across user-facing sources, contextual
 * top Back links and breadcrumbs, accessible table row links, floating/flipping
 * row menus, searchable roster picker, scroll affordance and compact gradebook,
 * and scoped staff concerns list with pending nav badges.
 */
class ConcernsBatchBTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, mixed>
     */
    private function buildConcernFixture(): array
    {
        $suffix = substr(uniqid(), -6);

        $deptA = DB::table('academic_departments')->insertGetId([
            'department_code' => 'DA'.$suffix,
            'department_name' => 'Department A',
            'college_name' => 'College A',
            'is_active' => 1,
        ]);
        $deptB = DB::table('academic_departments')->insertGetId([
            'department_code' => 'DB'.$suffix,
            'department_name' => 'Department B',
            'college_name' => 'College B',
            'is_active' => 1,
        ]);

        $instructorA = User::factory()->create(['role_code' => 'INSTRUCTOR', 'department_id' => $deptA, 'two_factor_confirmed_at' => now()]);
        $instructorB = User::factory()->create(['role_code' => 'INSTRUCTOR', 'department_id' => $deptB, 'two_factor_confirmed_at' => now()]);
        $phA = User::factory()->create(['role_code' => 'PROGRAM_HEAD', 'department_id' => $deptA, 'two_factor_confirmed_at' => now()]);
        $phB = User::factory()->create(['role_code' => 'PROGRAM_HEAD', 'department_id' => $deptB, 'two_factor_confirmed_at' => now()]);
        $deanA = User::factory()->create(['role_code' => 'COLLEGE_DEAN', 'department_id' => $deptA, 'two_factor_confirmed_at' => now()]);
        $deanB = User::factory()->create(['role_code' => 'COLLEGE_DEAN', 'department_id' => $deptB, 'two_factor_confirmed_at' => now()]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $vpaa = User::factory()->create(['role_code' => 'VPAA', 'two_factor_confirmed_at' => now()]);
        $admin = User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);
        $auditor = User::factory()->create(['role_code' => 'AUDITOR', 'two_factor_confirmed_at' => now()]);

        $studentA = User::factory()->create([
            'role_code' => 'STUDENT',
            'display_name' => 'Juan Dela Cruz',
            'student_number' => 'SA-'.$suffix,
        ]);
        $studentB = User::factory()->create([
            'role_code' => 'STUDENT',
            'display_name' => 'Maria Clara',
            'student_number' => 'SB-'.$suffix,
        ]);

        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'TB'.$suffix,
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $registrar->user_id,
        ]);
        $subjectA = DB::table('subjects')->insertGetId([
            'department_id' => $deptA,
            'subject_code' => 'ITA'.$suffix,
            'subject_title' => 'Subject Alpha',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
        $subjectB = DB::table('subjects')->insertGetId([
            'department_id' => $deptB,
            'subject_code' => 'ITB'.$suffix,
            'subject_title' => 'Subject Beta',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);

        $now = now('UTC');
        $sectionA = DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectA,
            'department_id' => $deptA,
            'section_code' => 'SECA'.$suffix,
            'instructor_user_id' => $instructorA->user_id,
            'program_head_user_id' => $phA->user_id,
            'college_dean_user_id' => $deanA->user_id,
            'grade_submission_deadline_utc' => $now->copy()->addDays(20)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => $now->copy()->addDays(34)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $registrar->user_id,
        ]);
        // Section B leaves PH/Dean null to also exercise department fallback scope.
        $sectionB = DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectB,
            'department_id' => $deptB,
            'section_code' => 'SECB'.$suffix,
            'instructor_user_id' => $instructorB->user_id,
            'program_head_user_id' => null,
            'college_dean_user_id' => null,
            'grade_submission_deadline_utc' => $now->copy()->addDays(20)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => $now->copy()->addDays(34)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $registrar->user_id,
        ]);

        $enrollmentA = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionA,
            'student_user_id' => $studentA->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $registrar->user_id,
        ]);
        $enrollmentB = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionB,
            'student_user_id' => $studentB->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $registrar->user_id,
        ]);

        $this->actingAs($studentA)->withSession($this->activeSession())
            ->post(route('student.concerns.store', $enrollmentA), [
                'category' => 'GRADE_QUERY',
                'message' => 'Concern alpha open message.',
            ])->assertRedirect(route('student.concerns.index'));
        $ticketAOpen = (int) DB::table('grade_concern_tickets')->where('enrollment_id', $enrollmentA)->value('ticket_id');

        $this->actingAs($studentA)->withSession($this->activeSession())
            ->post(route('student.concerns.store', $enrollmentA), [
                'category' => 'COMPUTATION_QUERY',
                'message' => 'Concern alpha resolved message.',
            ])->assertRedirect(route('student.concerns.index'));
        $ticketAResolved = (int) DB::table('grade_concern_tickets')
            ->where('enrollment_id', $enrollmentA)
            ->where('ticket_id', '!=', $ticketAOpen)
            ->value('ticket_id');

        DB::transaction(fn () => DB::statement(
            'EXEC dbo.usp_UpdateGradeConcernTicket @actor_user_id = ?, @ticket_id = ?, @ticket_status = ?, @staff_response = ?, @assigned_to = ?',
            [$instructorA->user_id, $ticketAResolved, 'IN_REVIEW', 'Checking.', null]
        ));
        DB::transaction(fn () => DB::statement(
            'EXEC dbo.usp_UpdateGradeConcernTicket @actor_user_id = ?, @ticket_id = ?, @ticket_status = ?, @staff_response = ?, @assigned_to = ?',
            [$instructorA->user_id, $ticketAResolved, 'RESOLVED', 'Done.', null]
        ));

        $this->actingAs($studentB)->withSession($this->activeSession())
            ->post(route('student.concerns.store', $enrollmentB), [
                'category' => 'MISSING_GRADE',
                'message' => 'Concern beta open message.',
            ])->assertRedirect(route('student.concerns.index'));
        $ticketBOpen = (int) DB::table('grade_concern_tickets')->where('enrollment_id', $enrollmentB)->value('ticket_id');

        return compact(
            'instructorA', 'instructorB', 'phA', 'phB', 'deanA', 'deanB',
            'registrar', 'vpaa', 'admin', 'auditor', 'studentA', 'studentB',
            'sectionA', 'sectionB', 'enrollmentA', 'enrollmentB',
            'ticketAOpen', 'ticketAResolved', 'ticketBOpen', 'termId'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingSession(User $user, string $stage): array
    {
        $fresh = $user->fresh();

        return [
            'auth.pending' => [
                'user_id' => $fresh->user_id,
                'stage' => $stage,
                'expires_at' => time() + 600,
                'account_state' => [
                    'session_epoch' => (int) $fresh->session_epoch,
                    'is_active' => (bool) $fresh->is_active,
                    'must_change_password' => (bool) $fresh->must_change_password,
                    'role_code' => (string) $fresh->role_code,
                    'email' => (string) $fresh->email,
                    'student_number' => $fresh->student_number === null ? null : (string) $fresh->student_number,
                    'department_id' => $fresh->department_id === null ? null : (int) $fresh->department_id,
                    'two_factor_confirmed_at' => $fresh->getRawOriginal('two_factor_confirmed_at') === null
                        ? null
                        : (string) $fresh->getRawOriginal('two_factor_confirmed_at'),
                ],
            ],
        ];
    }

    public function test_first_login_password_and_enrollment_use_compact_layout_and_bullet_instructions(): void
    {
        $user = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'must_change_password' => true,
            'two_factor_confirmed_at' => null,
        ]);

        $firstLogin = $this->withSession($this->pendingSession($user, AuthSession::STAGE_FIRST_LOGIN_PASSWORD))
            ->get(route('security.first-login-password'));
        $firstLogin->assertOk();
        $firstLogin->assertSee('page-auth--compact', false);

        $enrollUser = User::factory()->create([
            'role_code' => 'INSTRUCTOR',
            'must_change_password' => false,
            'two_factor_confirmed_at' => null,
            'two_factor_secret' => app(TotpService::class)->generateSecret(),
        ]);

        $step2 = $this->withSession($this->pendingSession($enrollUser, AuthSession::STAGE_FIRST_FACTOR_ENROLLMENT))
            ->get(route('security.first-factor-enrollment'));
        $step2->assertOk();
        $step2->assertSee('page-auth--compact', false);
        $step2->assertSee('auth-steps-list', false);

        $ackView = (string) file_get_contents(resource_path('views/auth/first-factor-enrollment-acknowledge.blade.php'));
        $this->assertStringContainsString('page-auth--compact', $ackView);
        $this->assertStringContainsString('auth-steps-list', $ackView);
    }

    public function test_no_prose_em_or_en_dashes_in_user_facing_sources(): void
    {
        $offenders = [];
        $targets = [];

        $viewIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($viewIt as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $targets[] = $file->getPathname();
            }
        }

        foreach ([resource_path('js'), public_path('js')] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $jsIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($jsIt as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.js')) {
                    $targets[] = $file->getPathname();
                }
            }
        }

        $appIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($appIt as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                $targets[] = $file->getPathname();
            }
        }

        foreach ($targets as $path) {
            $content = (string) file_get_contents($path);
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
            $isPhp = str_ends_with($path, '.php') && ! str_ends_with($path, '.blade.php');
            $isJs = str_ends_with($path, '.js');

            if ($isPhp) {
                $tokens = token_get_all($content);
                foreach ($tokens as $token) {
                    if (! is_array($token)) {
                        continue;
                    }
                    [$id, $text, $line] = $token;
                    if (! in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                        continue;
                    }
                    $inner = trim($text, "'\"");
                    if ($inner === '—') {
                        continue;
                    }
                    if (preg_match('/[—–]/u', $text)) {
                        $offenders[] = "{$relative}:{$line}: {$text}";
                    }
                }

                continue;
            }

            if ($isJs) {
                // Strip block comments and single-line comments before scanning.
                $stripped = (string) preg_replace('!/\*.*?\*/!s', '', $content);
                $lines = explode("\n", $stripped);
                foreach ($lines as $idx => $lineText) {
                    $trimmed = trim($lineText);
                    if (str_starts_with($trimmed, '//')) {
                        continue;
                    }
                    // Allow standalone single-char missing-value glyph literal '—' / "—".
                    $withoutPlaceholder = (string) preg_replace("/(['\"])—\\1/u", '', $lineText);
                    if (preg_match('/[—–]/u', $withoutPlaceholder)) {
                        $offenders[] = "{$relative}:".($idx + 1).': '.$trimmed;
                    }
                }

                continue;
            }

            // Blade view: strip Blade comments and HTML comments.
            $stripped = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $content);
            $stripped = (string) preg_replace('/<!--.*?-->/s', '', $stripped);
            $lines = explode("\n", $stripped);
            foreach ($lines as $idx => $lineText) {
                $withoutPlaceholder = (string) preg_replace("/(['\"])—\\1/u", '', $lineText);
                $withoutPlaceholder = (string) preg_replace('/>\s*—\s*</u', '><', $withoutPlaceholder);
                $withoutPlaceholder = (string) preg_replace('/@else\s*—\s*@endif/u', '', $withoutPlaceholder);
                $withoutPlaceholder = (string) preg_replace('/@endif/u', '', $withoutPlaceholder);
                if (trim($withoutPlaceholder) === '—') {
                    continue;
                }
                if (preg_match('/[—–]/u', $withoutPlaceholder)) {
                    $offenders[] = "{$relative}:".($idx + 1).': '.trim($lineText);
                }
            }
        }

        $this->assertSame([], $offenders, "Prose em/en dashes found:\n".implode("\n", array_slice($offenders, 0, 25)));
    }

    public function test_staff_concerns_list_enforces_scope_masking_filters_and_badges(): void
    {
        $ctx = $this->buildConcernFixture();

        // Unauthorized roles are forbidden on GET /concerns.
        foreach ([$ctx['studentA'], $ctx['admin'], $ctx['auditor'], $ctx['vpaa']] as $denied) {
            $this->actingAs($denied)->withSession($this->activeSession())
                ->get('/concerns')
                ->assertForbidden();
        }

        // Instructor A sees own section concerns only (unmasked), pending badge = 1 (OPEN only, not RESOLVED).
        $instPage = $this->actingAs($ctx['instructorA'])->withSession($this->activeSession())
            ->get('/concerns');
        $instPage->assertOk();
        $instPage->assertSeeText('Concern alpha open message.');
        $instPage->assertSeeText('Concern alpha resolved message.');
        $instPage->assertSeeText('Juan Dela Cruz');
        $instPage->assertDontSeeText('Concern beta open message.');
        $instPage->assertDontSeeText('Maria Clara');

        $instFiltered = $this->actingAs($ctx['instructorA'])->withSession($this->activeSession())
            ->get('/concerns?status=OPEN');
        $instFiltered->assertOk();
        $instFiltered->assertSeeText('Concern alpha open message.');
        $instFiltered->assertDontSeeText('Concern alpha resolved message.');

        $instNav = NavigationCatalog::groupsFor($ctx['instructorA'], 'concerns.index');
        $instConcerns = collect($instNav)->flatMap(fn (array $g) => $g['items'])->firstWhere('route', 'concerns.index');
        $this->assertNotNull($instConcerns);
        $this->assertSame(1, $instConcerns['pending_count']);

        // Registrar sees all concerns (unmasked), pending badge = 2.
        $regPage = $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/concerns');
        $regPage->assertOk();
        $regPage->assertSeeText('Concern alpha open message.');
        $regPage->assertSeeText('Concern beta open message.');
        $regPage->assertSeeText('Juan Dela Cruz');
        $regPage->assertSeeText('Maria Clara');

        $regNav = NavigationCatalog::groupsFor($ctx['registrar'], 'concerns.index');
        $regConcerns = collect($regNav)->flatMap(fn (array $g) => $g['items'])->firstWhere('route', 'concerns.index');
        $this->assertNotNull($regConcerns);
        $this->assertSame(2, $regConcerns['pending_count']);

        // Program Head A sees scoped concerns masked, read-only on detail, 403 on other dept and PATCH.
        $phPage = $this->actingAs($ctx['phA'])->withSession($this->activeSession())
            ->get('/concerns');
        $phPage->assertOk();
        $phPage->assertSeeText('Concern alpha open message.');
        $phPage->assertDontSeeText('Concern beta open message.');
        $phPage->assertDontSeeText('Juan Dela Cruz');
        $phPage->assertSee('data-privacy-mask-note', false);

        $phDetail = $this->actingAs($ctx['phA'])->withSession($this->activeSession())
            ->get(route('concerns.show', $ctx['ticketAOpen']));
        $phDetail->assertOk();
        $phDetail->assertDontSeeText('Juan Dela Cruz');
        $phDetail->assertDontSee('id="respond-heading"', false);
        $phDetail->assertSee('data-privacy-mask-note', false);
        $phDetail->assertSee(route('concerns.index'), false);

        $this->actingAs($ctx['phA'])->withSession($this->activeSession())
            ->get(route('concerns.show', $ctx['ticketBOpen']))
            ->assertForbidden();
        $this->actingAs($ctx['phA'])->withSession($this->activeSession())
            ->patch(route('concerns.update', $ctx['ticketAOpen']), ['ticket_status' => 'IN_REVIEW', 'staff_response' => 'Denied'])
            ->assertForbidden();

        // Program Head B sees Section B via department fallback (PH column null), masked.
        $phBPage = $this->actingAs($ctx['phB'])->withSession($this->activeSession())
            ->get('/concerns');
        $phBPage->assertOk();
        $phBPage->assertSeeText('Concern beta open message.');
        $phBPage->assertDontSeeText('Concern alpha open message.');
        $phBPage->assertDontSeeText('Maria Clara');

        // College Dean A sees Section A (unmasked), read-only, 403 on Section B and PATCH.
        $deanPage = $this->actingAs($ctx['deanA'])->withSession($this->activeSession())
            ->get('/concerns');
        $deanPage->assertOk();
        $deanPage->assertSeeText('Concern alpha open message.');
        $deanPage->assertSeeText('Juan Dela Cruz');
        $deanPage->assertDontSeeText('Concern beta open message.');

        $deanDetail = $this->actingAs($ctx['deanA'])->withSession($this->activeSession())
            ->get(route('concerns.show', $ctx['ticketAOpen']));
        $deanDetail->assertOk();
        $deanDetail->assertDontSee('id="respond-heading"', false);
        $deanDetail->assertSee(route('concerns.index'), false);

        $this->actingAs($ctx['deanA'])->withSession($this->activeSession())
            ->get(route('concerns.show', $ctx['ticketBOpen']))
            ->assertForbidden();
        $this->actingAs($ctx['deanA'])->withSession($this->activeSession())
            ->patch(route('concerns.update', $ctx['ticketAOpen']), ['ticket_status' => 'IN_REVIEW', 'staff_response' => 'Denied'])
            ->assertForbidden();
    }

    public function test_detail_pages_render_top_back_link_and_contextual_breadcrumbs(): void
    {
        $ctx = $this->buildConcernFixture();

        $detail = $this->actingAs($ctx['instructorA'])->withSession($this->activeSession())
            ->get(route('concerns.show', $ctx['ticketAOpen']));
        $detail->assertOk();
        $detail->assertSee('data-back-link', false);
        $detail->assertSee(route('concerns.index'), false);

        $studentDetail = $this->actingAs($ctx['studentA'])->withSession($this->activeSession())
            ->get(route('concerns.show', $ctx['ticketAOpen']));
        $studentDetail->assertOk();
        $studentDetail->assertSee('data-back-link', false);
        $studentDetail->assertSee(route('student.concerns.index'), false);

        $roster = $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get(route('registrar.sections.enrollments', $ctx['sectionA']));
        $roster->assertOk();
        $roster->assertSee('data-back-link', false);
        $roster->assertSee(route('registrar.sections.index'), false);
        $roster->assertSee('data-searchable-select', false);

        $adminShow = $this->actingAs($ctx['admin'])->withSession($this->activeSession())
            ->get(route('admin.users.show', $ctx['studentA']));
        $adminShow->assertOk();
        $adminShow->assertSee('data-back-link', false);
        $adminShow->assertSee(route('admin.users.index'), false);

        $gradebook = $this->actingAs($ctx['instructorA'])->withSession($this->activeSession())
            ->get(route('instructor.sections.gradebook', $ctx['sectionA']));
        $gradebook->assertOk();
        $gradebook->assertSee('data-back-link', false);
        $gradebook->assertSee(route('instructor.sections.index'), false);
    }

    public function test_tables_provide_accessible_links_floating_row_menus_and_scroll_affordance(): void
    {
        $ctx = $this->buildConcernFixture();

        $users = $this->actingAs($ctx['admin'])->withSession($this->activeSession())
            ->get(route('admin.users.index'));
        $users->assertOk();
        $users->assertSee('table-row-link', false);

        $sections = $this->actingAs($ctx['instructorA'])->withSession($this->activeSession())
            ->get(route('instructor.sections.index'));
        $sections->assertOk();
        $sections->assertSee('table-row-link', false);

        $studentConcerns = $this->actingAs($ctx['studentA'])->withSession($this->activeSession())
            ->get(route('student.concerns.index'));
        $studentConcerns->assertOk();
        $studentConcerns->assertSee('table-row-link', false);

        $js = (string) file_get_contents(resource_path('js/app.js'));
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('data-row-menu-floating', $js);
        $this->assertStringContainsString('is-flipped', $js);
        $this->assertStringContainsString('position: fixed', $css);
        $this->assertStringContainsString('data-scroll-hint', $js);
        $this->assertStringContainsString('data-scroll-right', $js);
        $this->assertStringContainsString('Norm. %', (string) file_get_contents(resource_path('views/instructor/sections/gradebook.blade.php')));
    }
}
