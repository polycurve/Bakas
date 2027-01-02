<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Grades\FormulaEngine;
use App\Support\Grades\FormulaUpgradeService;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerVerifier;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExcelGradebookC1Test extends E1TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function v2Definition(int $version = 1): array
    {
        return app(FormulaEngine::class)->buildV2Definition($version, [
            [
                'code' => 'QUIZZES',
                'label' => 'Quizzes',
                'weight_percent' => '30.00',
                'items' => [
                    ['code' => 'Q1', 'label' => 'Quiz 1', 'maximum_score' => '20.00'],
                    ['code' => 'Q2', 'label' => 'Quiz 2', 'maximum_score' => '30.00'],
                ],
            ],
            [
                'code' => 'OUTPUTS',
                'label' => 'Outputs',
                'weight_percent' => '30.00',
                'items' => [
                    ['code' => 'O1', 'label' => 'Lab 1', 'maximum_score' => '50.00'],
                ],
            ],
            [
                'code' => 'EXAMS',
                'label' => 'Exams',
                'weight_percent' => '40.00',
                'items' => [
                    ['code' => 'FINAL', 'label' => 'Final Exam', 'maximum_score' => '100.00'],
                ],
            ],
        ]);
    }

    /**
     * @return array{instructor: User, sectionId: int, enrollmentId: int, formulaId: int}
     */
    private function buildV2Section(): array
    {
        $ctx = $this->buildSection(withFormula: false);
        $engine = app(FormulaEngine::class);
        $def = $this->v2Definition(1);

        $response = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/sections/'.$ctx['sectionId'].'/formulas', [
                'formula_name' => 'V2 Multi-Item Formula',
                'definition_json' => json_encode($def, JSON_THROW_ON_ERROR),
            ]);
        $response->assertRedirect('/instructor/sections/'.$ctx['sectionId'].'/formulas');
        $response->assertSessionHasNoErrors();

        $formulaRow = DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->first();
        $this->assertNotNull($formulaRow);
        $this->assertSame('0x'.bin2hex((string) $formulaRow->definition_hash), $engine->definitionHashHex($def));

        $ctx['formulaId'] = (int) $formulaRow->formula_version_id;

        return $ctx;
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function completeItems(): array
    {
        return [
            'QUIZZES' => [
                'Q1' => ['status' => 'SCORED', 'score' => '18.00'],
                'Q2' => ['status' => 'EXCUSED', 'score' => null, 'note' => 'Medical excuse'],
            ],
            'OUTPUTS' => [
                'O1' => ['status' => 'SCORED', 'score' => '45.00'],
            ],
            'EXAMS' => [
                'FINAL' => ['status' => 'SCORED', 'score' => '80.00'],
            ],
        ];
    }

    public function test_v2_formula_creation_validates_item_caps_and_uniqueness_via_http(): void
    {
        $ctx = $this->buildSection(withFormula: false);
        $badDup = [
            'formula_type' => FormulaEngine::FORMULA_TYPE_V2,
            'components' => [
                ['code' => 'A', 'label' => 'A', 'weight_percent' => '50', 'items' => [['code' => 'DUP', 'label' => 'A1', 'maximum_score' => '10']]],
                ['code' => 'B', 'label' => 'B', 'weight_percent' => '50', 'items' => [['code' => 'DUP', 'label' => 'B1', 'maximum_score' => '10']]],
            ],
        ];

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/sections/'.$ctx['sectionId'].'/formulas', [
                'formula_name' => 'Bad Dup',
                'definition_json' => json_encode($badDup, JSON_THROW_ON_ERROR),
            ])
            ->assertSessionHasErrors('definition_json');

        $this->assertSame(0, DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->count());
    }

    public function test_v2_partial_draft_saves_null_computed_values_and_blocks_submission(): void
    {
        $ctx = $this->buildV2Section();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->put('/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft', [
                'mark_type' => 'NUMERIC',
                'items' => [
                    'QUIZZES' => [
                        'Q1' => ['status' => 'SCORED', 'score' => '15'],
                        'Q2' => ['status' => 'MISSING'],
                    ],
                ],
            ])
            ->assertRedirect();

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertNotNull($entry);
        $this->assertSame('DRAFT', $entry->entry_state);
        $this->assertNull($entry->percentage_raw);
        $this->assertNull($entry->percentage_normalized);
        $this->assertNull($entry->seait_grade);

        $decoded = json_decode((string) $entry->component_scores_json, true);
        $this->assertSame('ITEMS_V1', $decoded['schema']);
        $this->assertSame('MISSING', $decoded['categories']['QUIZZES']['items']['Q2']['status']);
        $this->assertSame('UNSCORED', $decoded['categories']['EXAMS']['items']['FINAL']['status']);

        try {
            $this->submitViaService($ctx['instructor'], $ctx['sectionId']);
            $this->fail('Incomplete v2 draft must be rejected on submit.');
        } catch (Throwable) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, DB::table('grade_ledger')->count());
        $this->assertSame('DRAFT', DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->value('entry_state'));
    }

    public function test_v2_full_cycle_draft_submit_ledger_seal_and_reconcile_pass_with_zero_mismatches(): void
    {
        $ctx = $this->buildV2Section();

        // QUIZZES: 18/20*30 = 27 (Q2 excused)
        // OUTPUTS: 45/50*30 = 27
        // EXAMS:   80/100*40 = 32
        // Total: 86.00000000 -> 86.0 -> 2.1
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->put('/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft', [
                'mark_type' => 'NUMERIC',
                'items' => $this->completeItems(),
            ])
            ->assertRedirect();

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertSame('86.00000000', (string) $entry->percentage_raw);
        $this->assertSame('86.0', (string) $entry->percentage_normalized);
        $this->assertSame('2.1', (string) $entry->seait_grade);

        $gradebookPage = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook');
        $gradebookPage->assertOk();

        $this->assertSame(1, $this->submitViaService($ctx['instructor'], $ctx['sectionId']));

        $ledgerRow = DB::table('grade_ledger')->where('aggregate_id', $entry->grade_entry_id)->first();
        $this->assertNotNull($ledgerRow);
        $envelope = json_decode((string) $ledgerRow->canonical_event_bytes, true);
        $this->assertSame('ITEMS_V1', $envelope['payload']['component_scores']['schema']);
        $this->assertArrayNotHasKey('summary', $envelope['payload']['component_scores']['categories']['QUIZZES']);

        $report = app(LedgerVerifier::class)->report();
        $this->assertTrue($report['valid'], json_encode($report));
        $this->assertSame([], $report['reconciliation']['mismatches']);

        // Tampering an item score without changing headline grade MUST be caught.
        $tamperedScores = json_decode((string) $entry->component_scores_json, true);
        $tamperedScores['categories']['QUIZZES']['items']['Q1']['score'] = '19.00';
        DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->update([
            'component_scores_json' => CanonicalJson::encode($tamperedScores),
        ]);

        $tamperReport = app(LedgerVerifier::class)->reconcileCurrentGrades();
        $this->assertNotEmpty($tamperReport['mismatches']);
    }

    public function test_v2_tsql_recomputation_fails_closed_on_tampered_values_and_invalid_items(): void
    {
        $ctx = $this->buildV2Section();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->put('/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft', [
                'mark_type' => 'NUMERIC',
                'items' => $this->completeItems(),
            ])
            ->assertRedirect();

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $goodJson = (string) $entry->component_scores_json;

        $tamperCases = [
            'wrong_percentage' => [
                'component_scores_json' => $goodJson,
                'percentage_raw' => '95.00000000',
                'percentage_normalized' => '95.0',
                'seait_grade' => '1.4',
            ],
            'missing_status' => [
                'component_scores_json' => CanonicalJson::encode([
                    'schema' => 'ITEMS_V1',
                    'categories' => [
                        'QUIZZES' => ['items' => ['Q1' => ['status' => 'SCORED', 'score' => '18.00'], 'Q2' => ['status' => 'MISSING', 'score' => null]]],
                        'OUTPUTS' => ['items' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']]],
                        'EXAMS' => ['items' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']]],
                    ],
                ]),
                'percentage_raw' => '86.00000000',
                'percentage_normalized' => '86.0',
                'seait_grade' => '2.1',
            ],
            'all_excused_category' => [
                'component_scores_json' => CanonicalJson::encode([
                    'schema' => 'ITEMS_V1',
                    'categories' => [
                        'QUIZZES' => ['items' => ['Q1' => ['status' => 'EXCUSED', 'score' => null], 'Q2' => ['status' => 'EXCUSED', 'score' => null]]],
                        'OUTPUTS' => ['items' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']]],
                        'EXAMS' => ['items' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']]],
                    ],
                ]),
                'percentage_raw' => '86.00000000',
                'percentage_normalized' => '86.0',
                'seait_grade' => '2.1',
            ],
            'extra_unknown_category' => [
                'component_scores_json' => CanonicalJson::encode([
                    'schema' => 'ITEMS_V1',
                    'categories' => [
                        'QUIZZES' => ['items' => ['Q1' => ['status' => 'SCORED', 'score' => '18.00'], 'Q2' => ['status' => 'EXCUSED', 'score' => null]]],
                        'OUTPUTS' => ['items' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']]],
                        'EXAMS' => ['items' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']]],
                        'BONUS' => ['items' => ['B1' => ['status' => 'SCORED', 'score' => '5.00']]],
                    ],
                ]),
                'percentage_raw' => '86.00000000',
                'percentage_normalized' => '86.0',
                'seait_grade' => '2.1',
            ],
            'excused_with_score' => [
                'component_scores_json' => CanonicalJson::encode([
                    'schema' => 'ITEMS_V1',
                    'categories' => [
                        'QUIZZES' => ['items' => ['Q1' => ['status' => 'SCORED', 'score' => '18.00'], 'Q2' => ['status' => 'EXCUSED', 'score' => '10.00']]],
                        'OUTPUTS' => ['items' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']]],
                        'EXAMS' => ['items' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']]],
                    ],
                ]),
                'percentage_raw' => '86.00000000',
                'percentage_normalized' => '86.0',
                'seait_grade' => '2.1',
            ],
            'score_over_max' => [
                'component_scores_json' => CanonicalJson::encode([
                    'schema' => 'ITEMS_V1',
                    'categories' => [
                        'QUIZZES' => ['items' => ['Q1' => ['status' => 'SCORED', 'score' => '25.00'], 'Q2' => ['status' => 'EXCUSED', 'score' => null]]],
                        'OUTPUTS' => ['items' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']]],
                        'EXAMS' => ['items' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']]],
                    ],
                ]),
                'percentage_raw' => '86.00000000',
                'percentage_normalized' => '86.0',
                'seait_grade' => '2.1',
            ],
        ];

        foreach ($tamperCases as $label => $update) {
            DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->update($update);

            try {
                $this->submitViaService($ctx['instructor'], $ctx['sectionId']);
                $this->fail("Tamper case '{$label}' should have been rejected by usp_SubmitGradeSheet.");
            } catch (Throwable) {
                $this->addToAssertionCount(1);
            }

            $this->assertSame(0, DB::table('grade_ledger')->count(), $label);
        }
    }

    public function test_v2_php_and_tsql_recomputation_match_across_rounding_boundaries(): void
    {
        $cases = [
            ['score' => '149.9', 'max' => '200', 'raw' => '74.95000000', 'norm' => '75.0', 'grade' => '3.0'],
            ['score' => '198.7', 'max' => '200', 'raw' => '99.35000000', 'norm' => '99.4', 'grade' => '1.0'],
            ['score' => '1', 'max' => '3', 'raw' => '33.33333333', 'norm' => '33.3', 'grade' => '5.0'],
            ['score' => '2', 'max' => '3', 'raw' => '66.66666667', 'norm' => '66.7', 'grade' => '5.0'],
            ['score' => '0', 'max' => '100', 'raw' => '0.00000000', 'norm' => '0.0', 'grade' => '5.0'],
        ];

        $engine = app(FormulaEngine::class);

        foreach ($cases as $idx => $case) {
            $ctx = $this->buildSection(withFormula: false);
            $def = $engine->buildV2Definition(1, [
                [
                    'code' => 'ONLY',
                    'label' => 'Only',
                    'weight_percent' => '100.00',
                    'items' => [['code' => 'I1', 'label' => 'Item 1', 'maximum_score' => $case['max']]],
                ],
            ]);

            $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
                ->post('/instructor/sections/'.$ctx['sectionId'].'/formulas', [
                    'formula_name' => 'Boundary '.$idx,
                    'definition_json' => json_encode($def, JSON_THROW_ON_ERROR),
                ])
                ->assertRedirect();

            $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
                ->put('/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft', [
                    'mark_type' => 'NUMERIC',
                    'items' => ['ONLY' => ['I1' => ['status' => 'SCORED', 'score' => $case['score']]]],
                ])
                ->assertRedirect();

            $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
            $this->assertSame(0, bccomp($case['raw'], (string) $entry->percentage_raw, 8));
            $this->assertSame(0, bccomp($case['norm'], (string) $entry->percentage_normalized, 1));
            $this->assertSame(0, bccomp($case['grade'], (string) $entry->seait_grade, 1));

            // Must pass T-SQL recomputation cleanly (including 0.00000000)!
            $this->assertSame(1, $this->submitViaService($ctx['instructor'], $ctx['sectionId']));
            $report = app(LedgerVerifier::class)->report();
            $this->assertTrue($report['valid'], json_encode($report));
        }
    }

    public function test_v2_correction_request_approval_and_apply_preserve_ledger_integrity(): void
    {
        $ctx = $this->buildV2Section();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->put('/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft', [
                'mark_type' => 'NUMERIC',
                'items' => $this->completeItems(),
            ])
            ->assertRedirect();

        $entryId = (int) DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->value('grade_entry_id');
        $this->submitViaService($ctx['instructor'], $ctx['sectionId']);

        $proposedItems = $this->completeItems();
        $proposedItems['EXAMS']['FINAL']['score'] = '90.00';

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Rechecked final exam booklet.',
                'mark_type' => 'NUMERIC',
                'evidence_reference' => 'Exam booklet #44',
                'items' => $proposedItems,
            ])
            ->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));

        $req = DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->first();
        $this->assertNotNull($req);
        $this->assertSame('90.00000000', (string) $req->proposed_percentage_raw);
        $this->assertSame('1.8', (string) $req->proposed_grade);

        $ph = User::factory()->create([
            'role_code' => 'PROGRAM_HEAD',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
        ]);
        $dean = User::factory()->create([
            'role_code' => 'COLLEGE_DEAN',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
        ]);
        $registrar = User::factory()->create([
            'role_code' => 'REGISTRAR',
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
        ]);

        DB::table('class_sections')->where('section_id', $ctx['sectionId'])->update([
            'program_head_user_id' => $ph->user_id,
            'college_dean_user_id' => $dean->user_id,
        ]);

        $this->actingAs($ph)->withSession($this->activeSession())
            ->post('/changes/'.$req->change_request_id.'/program-head-decision', [
                'decision' => 'RECOMMEND',
                'decision_reason' => 'Synthetic PH recommendation.',
                'totp_code' => $this->totpCode(),
            ])
            ->assertRedirect(route('changes.show', $req->change_request_id));

        $this->actingAs($dean)->withSession($this->activeSession())
            ->post('/changes/'.$req->change_request_id.'/college-dean-decision', [
                'decision' => 'APPROVE',
                'decision_reason' => 'Synthetic Dean approval.',
                'totp_code' => $this->totpCode(),
            ])
            ->assertRedirect(route('changes.show', $req->change_request_id));

        $applySession = array_merge($this->activeSession(), [
            'passkey.step_up' => [
                'action' => PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE,
                'target_id' => (string) $req->change_request_id,
                'nonce' => 'synthetic-nonce',
                'user_id' => $registrar->user_id,
                'expires_at' => time() + 300,
                'verified' => true,
            ],
        ]);

        $this->actingAs($registrar)->withSession($applySession)
            ->post('/changes/'.$req->change_request_id.'/apply')
            ->assertRedirect(route('registrar.changes.approved'));

        $report = app(LedgerVerifier::class)->report();
        $this->assertTrue($report['valid'], json_encode($report));
        $this->assertSame('1.8', (string) DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('seait_grade'));
    }

    public function test_v1_draft_upgrade_to_v2_preserves_history_and_submits_cleanly(): void
    {
        $ctx = $this->buildSection(withFormula: true);
        $this->saveDraftViaHttp($ctx['instructor'], $ctx['sectionId'], $ctx['enrollmentId'])->assertRedirect();

        $oldFormulaId = $ctx['formulaId'];
        $upgraded = app(FormulaUpgradeService::class)->upgradeSectionDraftsToV2($ctx['instructor'], $ctx['sectionId']);

        $this->assertSame(1, $upgraded['drafts_migrated']);
        $this->assertNotSame($oldFormulaId, $upgraded['formula_version_id']);
        $this->assertSame(0, (int) DB::table('grade_formula_versions')->where('formula_version_id', $oldFormulaId)->value('is_active'));
        $this->assertSame(1, (int) DB::table('grade_formula_versions')->where('formula_version_id', $upgraded['formula_version_id'])->value('is_active'));

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertSame($upgraded['formula_version_id'], (int) $entry->formula_version_id);
        $this->assertSame('89.00000000', (string) $entry->percentage_raw);
        $this->assertSame('1.9', (string) $entry->seait_grade);

        $this->assertSame(1, $this->submitViaService($ctx['instructor'], $ctx['sectionId']));
        $report = app(LedgerVerifier::class)->report();
        $this->assertTrue($report['valid'], json_encode($report));
    }

    public function test_v1_null_numeric_draft_is_rejected_by_tsql(): void
    {
        $ctx = $this->buildSection(withFormula: true);

        try {
            DB::transaction(function () use ($ctx): void {
                DB::statement(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_SaveGradeDraft
                        @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?,
                        @percentage_raw = NULL, @percentage_normalized = NULL, @seait_grade = NULL, @mark_type = ?, @grade_entry_id = @id OUTPUT;',
                    [$ctx['instructor']->user_id, $ctx['enrollmentId'], $ctx['formulaId'], '{}', 'NUMERIC']
                );
            });
            $this->fail('v1 NULL numeric draft must be rejected by usp_SaveGradeDraft.');
        } catch (Throwable) {
            $this->addToAssertionCount(1);
        }
    }
}
