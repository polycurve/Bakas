<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Batch E-2 finding 5: slip PDF completeness.
 *
 * - Issued and re-downloaded PDFs carry a watermark (VALID/SUPERSEDED/REVOKED
 *   + slip number), a completeness statement (subject count, term, verify URL)
 *   and the slip number.
 * - Re-downloads recover the verification URL and QR from a token stored only
 *   encrypted; the raw verification token is never stored in plaintext.
 * - Tampered snapshots/signatures stay refused on re-download; public
 *   verification behavior and minimal disclosure are unchanged.
 */
class SlipPdfCompletenessE2Test extends TestCase
{
    use DatabaseMigrations;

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
     * @return array<string, mixed>
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $registrar = User::factory()->create(['role_code' => 'REGISTRAR', 'two_factor_confirmed_at' => now()]);
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'display_name' => 'Synthetic Completeness Student',
            'student_number' => 'SYN-'.$suffix,
        ]);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $termCode = 'T'.$suffix;
        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => $termCode, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);

        $grades = [];

        foreach ([['ALP', '89.0', '1.9'], ['BET', '93.0', '1.6']] as [$prefix, $percentage, $grade]) {
            $subjectCode = $prefix.$suffix;
            $subjectId = DB::table('subjects')->insertGetId([
                'department_id' => $departmentId, 'subject_code' => $subjectCode, 'subject_title' => 'Synthetic '.$prefix,
                'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
            ]);
            $sectionId = DB::table('class_sections')->insertGetId([
                'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId,
                'section_code' => 'SEC'.$prefix.$suffix, 'instructor_user_id' => $instructor->user_id,
                'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
                'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
                'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
            ]);
            $enrollmentId = DB::table('enrollments')->insertGetId([
                'section_id' => $sectionId, 'student_user_id' => $student->user_id,
                'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
            ]);
            DB::table('grade_entries')->insertGetId([
                'enrollment_id' => $enrollmentId,
                'component_scores_json' => json_encode(['FINAL' => $percentage]),
                'percentage_raw' => number_format((float) $percentage, 8, '.', ''),
                'percentage_normalized' => $percentage,
                'seait_grade' => $grade,
                'entry_state' => 'SUBMITTED',
                'mark_type' => 'NUMERIC',
                'submitted_by' => $instructor->user_id,
                'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
            ]);
            $grades[] = [$subjectCode, $percentage, $grade];
        }

        return compact('instructor', 'registrar', 'student', 'termId', 'termCode', 'grades');
    }

    /**
     * Extract the text operators from Dompdf content streams (decompressing
     * Flate streams) so tests inspect the actual PDF, not only the template.
     */
    private function pdfText(string $pdf): string
    {
        $text = '';

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches) !== false) {
            foreach ($matches[1] as $raw) {
                $decoded = @gzuncompress($raw);

                if ($decoded === false) {
                    $decoded = @gzinflate($raw);
                }

                $decodedText = $decoded === false ? $raw : $decoded;
                // Dompdf encodes text as UTF-16BE-style strings with NULs between
                // ASCII characters; stripping NULs makes operators searchable.
                $text .= str_replace("\0", '', $decodedText)."\n";
            }
        }

        return $text;
    }

    private function assertRawTokenNotStored(string $token, int $slipId): void
    {
        $row = DB::selectOne(
            'SELECT verification_token_hash, verification_token_ciphertext, snapshot_bytes
             FROM dbo.grade_slips WHERE grade_slip_id = ?',
            [$slipId]
        );

        $this->assertNotNull($row);
        $this->assertNotNull($row->verification_token_ciphertext ?? null, 'Expected encrypted token storage for safe re-downloads.');
        $this->assertStringNotContainsString($token, (string) $row->verification_token_ciphertext);
        $this->assertStringNotContainsString($token, bin2hex((string) $row->snapshot_bytes));
        $this->assertTrue(hash_equals(hash('sha256', $token, true), (string) $row->verification_token_hash));
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{slip_id: int, token: string, verify_url: string, pdf: string}
     */
    private function issue(array $ctx): array
    {
        return app(SlipService::class)->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
    }

    public function test_issued_slip_pdf_has_valid_watermark_slip_number_completeness_and_no_raw_token_stored(): void
    {
        $ctx = $this->buildScenario();
        $issued = $this->issue($ctx);
        $slipId = $issued['slip_id'];

        $text = $this->pdfText($issued['pdf']);
        $this->assertStringContainsString('VALID', $text);
        $this->assertStringContainsString('SLIP #'.$slipId, $text);
        $this->assertStringContainsString('Completeness', $text);
        $this->assertStringContainsString('2 subjects', $text);
        $this->assertStringContainsString($ctx['termCode'], $text);
        $this->assertStringContainsString($issued['verify_url'], $text);
        $this->assertStringContainsString('Slip number', $text);

        $this->assertRawTokenNotStored($issued['token'], $slipId);

        // Public verify behavior and minimal disclosure unchanged.
        $this->get('/slips/verify/'.$issued['token'])
            ->assertOk()
            ->assertSee('Valid')
            ->assertDontSeeText('Synthetic Completeness Student')
            ->assertDontSeeText((string) $ctx['student']->student_number)
            ->assertDontSeeText('89.0')
            ->assertDontSeeText('1.9');
    }

    public function test_redownload_includes_verify_url_qr_slip_number_completeness_and_status_watermark_per_state(): void
    {
        $ctx = $this->buildScenario();
        $slips = app(SlipService::class);

        $first = $this->issue($ctx);   // becomes SUPERSEDED
        $second = $this->issue($ctx);  // becomes REVOKED
        $slips->revoke($ctx['registrar'], $second['slip_id'], 'Synthetic revocation for E-2 PDF state test.');
        $third = $this->issue($ctx);   // stays VALID

        $this->assertSame('SUPERSEDED', DB::table('grade_slips')->where('grade_slip_id', $first['slip_id'])->value('slip_status'));
        $this->assertSame('REVOKED', DB::table('grade_slips')->where('grade_slip_id', $second['slip_id'])->value('slip_status'));
        $this->assertSame('VALID', DB::table('grade_slips')->where('grade_slip_id', $third['slip_id'])->value('slip_status'));

        $this->get('/slips/verify/'.$first['token'])->assertOk()->assertSee('Superseded');
        $this->get('/slips/verify/'.$second['token'])->assertOk()->assertSee('Revoked');
        $this->get('/slips/verify/'.$third['token'])->assertOk()->assertSee('Valid');

        $cases = [
            ['issued' => $first, 'status' => 'SUPERSEDED'],
            ['issued' => $second, 'status' => 'REVOKED'],
            ['issued' => $third, 'status' => 'VALID'],
        ];

        foreach ($cases as $case) {
            $issued = $case['issued'];
            $slipId = $issued['slip_id'];
            $expectedStatus = $case['status'];

            foreach ([
                'student' => ['/student/slips/'.$slipId.'/pdf', $ctx['student']],
                'registrar' => ['/registrar/slips/'.$slipId.'/pdf', $ctx['registrar']],
            ] as $role => [$uri, $actor]) {
                $response = $this->actingAs($actor)->withSession($this->activeSession())->get($uri);
                $response->assertOk();
                $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
                $pdf = $response->getContent();
                $this->assertStringStartsWith('%PDF', $pdf, $role);
                $this->assertStringContainsString('/Subtype /Image', $pdf, $role.' re-download should include the QR image');

                $text = $this->pdfText($pdf);
                $this->assertStringContainsString($expectedStatus, $text, $role.' status watermark');
                $this->assertStringContainsString('SLIP #'.$slipId, $text, $role.' slip number watermark');
                $this->assertStringContainsString('Completeness', $text, $role.' completeness statement');
                $this->assertStringContainsString('2 subjects', $text, $role);
                $this->assertStringContainsString($ctx['termCode'], $text, $role);
                $this->assertStringContainsString($issued['verify_url'], $text, $role.' re-download verify URL');
            }

            $this->assertRawTokenNotStored($issued['token'], $slipId);
        }
    }

    public function test_tampered_snapshot_or_signature_is_refused_on_redownload_and_public_verify_unchanged(): void
    {
        $ctx = $this->buildScenario();
        $issued = $this->issue($ctx);
        $slipId = $issued['slip_id'];

        $originalHex = DB::selectOne('SELECT CONVERT(VARCHAR(MAX), snapshot_bytes, 1) AS h FROM dbo.grade_slips WHERE grade_slip_id = ?', [$slipId])->h;
        $originalSig = DB::selectOne('SELECT CONVERT(VARCHAR(66), signature, 1) AS h FROM dbo.grade_slips WHERE grade_slip_id = ?', [$slipId])->h;

        DB::statement('UPDATE dbo.grade_slips SET snapshot_bytes = 0x7B7D WHERE grade_slip_id = ?', [$slipId]);

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/slips/'.$slipId.'/pdf')->assertForbidden();
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/registrar/slips/'.$slipId.'/pdf')->assertForbidden();
        $this->get('/slips/verify/'.$issued['token'])->assertOk()->assertSee('Invalid');
        $this->assertFalse(app(SlipService::class)->compare($issued['token'], $ctx['grades'][0][0].' '.$ctx['grades'][0][2]."\n".$ctx['grades'][1][0].' '.$ctx['grades'][1][2]));

        DB::statement('UPDATE dbo.grade_slips SET snapshot_bytes = CONVERT(VARBINARY(MAX), ?, 1) WHERE grade_slip_id = ?', [$originalHex, $slipId]);
        DB::statement('UPDATE dbo.grade_slips SET signature = CONVERT(BINARY(32), ?, 1) WHERE grade_slip_id = ?', ['0x'.str_repeat('99', 32), $slipId]);

        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/slips/'.$slipId.'/pdf')->assertForbidden();
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/registrar/slips/'.$slipId.'/pdf')->assertForbidden();
        $this->get('/slips/verify/'.$issued['token'])->assertOk()->assertSee('Invalid');

        DB::statement('UPDATE dbo.grade_slips SET signature = CONVERT(BINARY(32), ?, 1) WHERE grade_slip_id = ?', [$originalSig, $slipId]);
        $this->get('/slips/verify/'.$issued['token'])->assertOk()->assertSee('Valid');
        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/slips/'.$slipId.'/pdf')->assertOk();
        $this->actingAs($ctx['registrar'])->withSession($this->activeSession())
            ->get('/registrar/slips/'.$slipId.'/pdf')->assertOk();
    }
}
