<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Design Polish V — Batch V-3: capped/two-column forms, formula-editor polish
 * (prefilled name suggestion, single component-type note, sticky weight bar,
 * version-history spacing), page-header pattern + empty states, public
 * slip-verify branding, human date in the slip PDF footer, and the
 * all-screens consistency audit hooks.
 *
 * Presentation/interaction only: routes, schema, procedures, auth, scope,
 * masking and audit behaviour are untouched.
 */
class DesignPolishV3Test extends TestCase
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
     * Extract the text shown by TJ/Tj operators from Dompdf content streams.
     *
     * Dompdf (Cezpdf) writes Unicode-font text as UTF-16BE literal strings and
     * may split a logical line (e.g. the large watermark) across several
     * TJ operations depending on platform font metrics, so the previous
     * whole-stream regex + NUL-strip search was brittle (CI failure on
     * SUPERSEDED while Windows passed). This parser walks each stream
     * linearly (using the declared /Length when present), decompresses it,
     * then decodes only the strings that are actually shown (TJ/Tj),
     * handling literal escapes, balanced parentheses and hex strings.
     */
    private function pdfText(string $pdf): string
    {
        $text = '';

        foreach ($this->pdfStreams($pdf) as $raw) {
            $decoded = @gzuncompress($raw);

            if ($decoded === false) {
                $decoded = @gzinflate($raw);
            }

            $decodedText = $decoded === false ? $raw : $decoded;
            $text .= $this->pdfShownText($decodedText);
        }

        return $text;
    }

    /**
     * @return array<int, string>
     */
    private function pdfStreams(string $pdf): array
    {
        $streams = [];
        $offset = 0;
        $total = strlen($pdf);

        while ($offset < $total) {
            $lf = strpos($pdf, "\nstream\n", $offset);
            $crlf = strpos($pdf, "\nstream\r\n", $offset);

            if ($lf === false && $crlf === false) {
                break;
            }

            $isCrlf = $crlf !== false && ($lf === false || $crlf < $lf);
            $keywordPos = $isCrlf ? $crlf : $lf;
            $dataStart = $keywordPos + ($isCrlf ? 9 : 8);

            $declaredLength = null;
            $headerStart = max($offset, $keywordPos - 1024);
            $header = substr($pdf, $headerStart, $keywordPos - $headerStart);

            if (preg_match_all('/\/Length\s+(\d+)/', $header, $lengthMatches) !== false && $lengthMatches[1] !== []) {
                $declaredLength = (int) end($lengthMatches[1]);
            }

            if ($declaredLength !== null && $declaredLength >= 0 && $dataStart + $declaredLength <= $total) {
                $streams[] = substr($pdf, $dataStart, $declaredLength);
                $offset = $dataStart + $declaredLength;
            } else {
                $endPos = strpos($pdf, "\nendstream", $dataStart);

                if ($endPos === false) {
                    break;
                }

                $streams[] = substr($pdf, $dataStart, $endPos - $dataStart);
                $offset = $endPos + 10;
            }
        }

        return $streams;
    }

    private function pdfShownText(string $stream): string
    {
        $text = '';
        $pending = [];
        $i = 0;
        $total = strlen($stream);

        while ($i < $total) {
            $char = $stream[$i];

            if ($char === '%') {
                while ($i < $total && $stream[$i] !== "\n" && $stream[$i] !== "\r") {
                    $i++;
                }

                continue;
            }

            if ($char === '(') {
                [$bytes, $i] = $this->pdfLiteralString($stream, $i);
                $pending[] = $this->pdfDecodeString($bytes);

                continue;
            }

            if ($char === '<') {
                if (($stream[$i + 1] ?? '') === '<') {
                    $i += 2;

                    continue;
                }

                [$bytes, $i] = $this->pdfHexString($stream, $i);
                $pending[] = $this->pdfDecodeString($bytes);

                continue;
            }

            if ($char === '/') {
                $i++;
                while ($i < $total && ! ctype_space($stream[$i]) && ! str_contains('()<>[]{}/%', $stream[$i])) {
                    $i++;
                }

                continue;
            }

            if (ctype_space($char) || str_contains('[]{}>)', $char)) {
                $i++;

                continue;
            }

            $start = $i;
            while ($i < $total && ! ctype_space($stream[$i]) && ! str_contains('()<>[]{}/%', $stream[$i])) {
                $i++;
            }

            if ($i === $start) {
                $i++;

                continue;
            }

            $token = substr($stream, $start, $i - $start);

            if ($token === 'TJ' || $token === 'Tj') {
                if ($pending !== []) {
                    $text .= implode('', $pending).' ';
                    $pending = [];
                }
            } elseif (preg_match('/[A-Za-z\'"]/', $token) === 1) {
                $pending = [];
            }
        }

        return $text;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function pdfLiteralString(string $stream, int $offset): array
    {
        $bytes = '';
        $depth = 1;
        $i = $offset + 1;
        $total = strlen($stream);

        while ($i < $total && $depth > 0) {
            $char = $stream[$i];

            if ($char === '\\') {
                $next = $stream[$i + 1] ?? '';

                if ($next === '') {
                    $i++;

                    break;
                }

                if ($next >= '0' && $next <= '7') {
                    $octal = $next;
                    $consumed = 1;
                    while ($consumed < 3 && isset($stream[$i + 1 + $consumed]) && $stream[$i + 1 + $consumed] >= '0' && $stream[$i + 1 + $consumed] <= '7') {
                        $octal .= $stream[$i + 1 + $consumed];
                        $consumed++;
                    }
                    $bytes .= chr(octdec($octal) % 256);
                    $i += 1 + $consumed;

                    continue;
                }

                $bytes .= match ($next) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    'b' => "\x08",
                    'f' => "\x0C",
                    "\r", "\n" => '',
                    default => $next,
                };
                $i += $next === "\r" && (($stream[$i + 2] ?? '') === "\n") ? 3 : 2;

                continue;
            }

            if ($char === '(') {
                $depth++;
                $bytes .= $char;
                $i++;

                continue;
            }

            if ($char === ')') {
                $depth--;
                $i++;

                if ($depth > 0) {
                    $bytes .= $char;
                }

                continue;
            }

            $bytes .= $char;
            $i++;
        }

        return [$bytes, $i];
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function pdfHexString(string $stream, int $offset): array
    {
        $hex = '';
        $i = $offset + 1;
        $total = strlen($stream);

        while ($i < $total && $stream[$i] !== '>') {
            if (ctype_xdigit($stream[$i])) {
                $hex .= $stream[$i];
            }
            $i++;
        }

        if ((strlen($hex) % 2) === 1) {
            $hex .= '0';
        }

        return [hex2bin($hex) ?: '', min($i + 1, $total)];
    }

    private function pdfDecodeString(string $bytes): string
    {
        if (str_starts_with($bytes, "\xFE\xFF")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }

        if (str_contains($bytes, "\0")) {
            $evenLength = strlen($bytes) - (strlen($bytes) % 2);

            return mb_convert_encoding(substr($bytes, 0, $evenLength), 'UTF-8', 'UTF-16BE');
        }

        return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
    }

    public function test_form_width_classes_cover_account_security_issue_slip_create_user_and_auth_forms(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach ([
            '.form-narrow',
            'max-width: 640px',
            '.form-grid',
            'grid-template-columns: minmax(150px, 190px) 1fr',
            '.form-grid > button[type="submit"]',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }

        $security = (string) file_get_contents(resource_path('views/profile/security.blade.php'));
        $this->assertStringContainsString('class="form-grid"', $security);
        $this->assertStringContainsString('data-loading-label="Updating password…"', $security);

        $slips = (string) file_get_contents(resource_path('views/registrar/slips/index.blade.php'));
        $this->assertStringContainsString('class="form-grid"', $slips);

        $createUser = (string) file_get_contents(resource_path('views/admin/users/create.blade.php'));
        $this->assertStringContainsString('class="form-grid"', $createUser);

        foreach (['auth/login.blade.php', 'auth/reset-password.blade.php', 'auth/first-login-password.blade.php'] as $view) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('class="form-narrow"', $source, $view.' must cap form width consistently');
        }

        $student = $this->makeUser('STUDENT', ['two_factor_confirmed_at' => now('UTC')]);
        $profile = $this->actingAs($student)->withSession($this->activeSession())->get('/profile/security');
        $profile->assertOk();
        $profile->assertSee('class="form-grid"', false);
        $this->post('/logout');

        $registrar = $this->makeUser('REGISTRAR');
        $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/slips')
            ->assertOk()
            ->assertSee('class="form-grid"', false);
        $this->post('/logout');

        $admin = $this->makeUser('ADMINISTRATOR');
        $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users/create')
            ->assertOk()
            ->assertSee('class="form-grid"', false);
        $this->post('/logout');

        $this->get('/login')->assertOk()->assertSee('class="form-narrow"', false);
        $this->get('/password/reset?token=t&email=a@example.test')
            ->assertOk()
            ->assertSee('class="form-narrow"', false);
    }

    public function test_formula_editor_prefills_name_shows_component_type_once_and_has_sticky_weight_bar(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentId = (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'FMT-V3', 'department_name' => 'Synthetic Department', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termId = (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'T-V3', 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'FMT301', 'subject_title' => 'Formula Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);
        $sectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => 'FMT-3A',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
        ]);

        $page = $this->actingAs($instructor)->withSession($this->activeSession())
            ->get('/instructor/sections/'.$sectionId.'/formulas');
        $page->assertOk();
        $content = $page->getContent();

        // Prefilled name suggestion from subject + section.
        $this->assertStringContainsString('value="FMT301 FMT-3A Grade Formula"', $content);
        // Component-type text appears exactly once (page guidance), never per component card.
        $this->assertSame(1, substr_count($content, 'Component type: Weighted component'));
        // Sticky total-weight bar hook + version-history heading with spacing hook.
        $this->assertStringContainsString('formula-weight-bar', $content);
        $page->assertSeeText('Version history');
        $this->assertStringContainsString('formula-history-heading', $content);

        $partial = (string) file_get_contents(resource_path('views/instructor/sections/partials/formula-components.blade.php'));
        $this->assertStringNotContainsString('Component type: Weighted component', $partial);
        $this->assertStringNotContainsString('data-component-type', $partial);

        $view = (string) file_get_contents(resource_path('views/instructor/sections/formulas.blade.php'));
        $this->assertStringContainsString('formula-history-heading', $view);
        $this->assertStringContainsString('Grade Formula', $view);

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.formula-weight-bar', $css);
        $this->assertStringContainsString('position: sticky', $css);
        $this->assertStringContainsString('.formula-history-heading', $css);
    }

    public function test_page_header_pattern_and_empty_states_on_key_pages(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach (['.page-head', '.page-subtitle', '.page-head-actions'] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }

        $student = $this->makeUser('STUDENT');
        $grades = $this->actingAs($student)->withSession($this->activeSession())->get('/student/grades');
        $grades->assertOk();
        $grades->assertSee('class="page-head"', false);
        $grades->assertSee('class="page-subtitle"', false);
        $grades->assertSee('class="empty-state"', false);
        $grades->assertSeeText('No grade records yet.');
        $grades->assertSee('href="'.route('dashboard').'"', false);
        $this->post('/logout');

        $registrar = $this->makeUser('REGISTRAR');
        $slips = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/slips');
        $slips->assertOk();
        $slips->assertSee('class="page-head"', false);
        $slips->assertSee('class="empty-state"', false);
        $slips->assertSeeText('No grade slips issued yet.');
        $this->post('/logout');

        $admin = $this->makeUser('ADMINISTRATOR');
        $users = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users');
        $users->assertOk();
        $users->assertSee('class="page-head"', false);
        $users->assertSee('page-head-actions', false);
        $users->assertSee('href="'.route('admin.users.create').'"', false);
        $users->assertSee('btn-primary', false);

        foreach ([
            'student/grades/index.blade.php',
            'student/slips/index.blade.php',
            'student/concerns/index.blade.php',
            'registrar/departments/index.blade.php',
            'registrar/terms/index.blade.php',
            'registrar/subjects/index.blade.php',
            'registrar/sections/index.blade.php',
            'instructor/sections/index.blade.php',
            'admin/users/index.blade.php',
            'admin/users/create.blade.php',
        ] as $view) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('page-head', $source, $view.' must use the page-head pattern');
            $this->assertStringContainsString('page-subtitle', $source, $view.' must include a page subtitle');
        }
    }

    public function test_public_verify_page_has_bakas_branding_without_changing_status_behaviour(): void
    {
        $page = $this->get('/slips/verify/'.str_repeat('a', 64));
        $page->assertOk();
        $page->assertSee('class="verify-brand"', false);
        $page->assertSeeText('BAKAS');
        $page->assertSeeText('Tamper-evident grade management and verification');
        $page->assertSee('class="icon icon-24"', false);
        $page->assertSeeText('Invalid');
        $page->assertSeeText('This page never displays names, student numbers, or grades.');
        $page->assertDontSee('data-password-toggle', false);

        $view = (string) file_get_contents(resource_path('views/slips/verify.blade.php'));
        $this->assertStringContainsString('verify-brand', $view);
        $this->assertStringContainsString('shield-check', $view);

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.page-verify .verify-brand', $css);
    }

    public function test_slip_pdf_footer_uses_human_date_format(): void
    {
        $snapshot = [
            'student_name' => 'Synthetic Footer Student',
            'student_number' => 'SYN-V3-1',
            'term_code' => '2026-2027-1S',
            'semester_name' => 'First Semester',
            'academic_year' => '2026-2027',
            'issued_at_utc' => '2027-01-11 02:58:00',
            'version_no' => 1,
            'grades' => [
                [
                    'subject_code' => 'FMT301',
                    'subject_title' => 'Formula Subject',
                    'units' => '3.00',
                    'mark_type' => 'NUMERIC',
                    'percentage_normalized' => '89.0',
                    'seait_grade' => '1.9',
                ],
            ],
        ];

        $pdf = app(SlipService::class)->renderPdf($snapshot, 'http://127.0.0.1:8128/slips/verify/'.str_repeat('b', 64), 1, 'VALID');
        $text = $this->pdfText($pdf);

        $this->assertStringContainsString('Jan 11, 2027, 10:58 AM', $text);
        $this->assertStringContainsString('Philippine Time', $text);
        $this->assertStringNotContainsString('2027-01-11 02:58:00', $text);
    }

    public function test_consistency_audit_hooks_icon_sizes_and_single_primary_action(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach (['.page-head {', '.page-subtitle', '.empty-state {', '.form-narrow', '.form-grid'] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }

        // Every icon size in every view stays on the 16/20/24 scale.
        $violations = [];
        foreach (config('view.paths') as $base) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));
            foreach ($files as $file) {
                if (! $file->isFile() || substr($file->getFilename(), -11) !== '.blade.php') {
                    continue;
                }
                $source = (string) file_get_contents($file->getPathname());
                if (preg_match_all('/<x-icon[^>]*:size="(\d+)"/', $source, $m) !== false) {
                    foreach ($m[1] as $size) {
                        if (! in_array($size, ['16', '20', '24'], true)) {
                            $violations[] = $file->getPathname().' size '.$size;
                        }
                    }
                }
            }
        }
        $this->assertSame([], $violations);

        // Dashboards keep exactly one primary action (existing ShellUi contract, spot-checked here).
        foreach (['INSTRUCTOR', 'STUDENT'] as $role) {
            $user = $this->makeUser($role);
            $response = $this->actingAs($user)->withSession($this->activeSession())->get('/dashboard');
            $response->assertOk();
            $this->assertSame(1, substr_count($response->getContent(), 'data-primary-action'), $role);
            $this->post('/logout');
        }
    }
}
