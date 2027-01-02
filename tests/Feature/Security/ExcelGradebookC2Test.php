<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Grades\FormulaEngine;
use App\Support\Ledger\CanonicalJson;
use Illuminate\Support\Facades\DB;

/**
 * Excel Gradebook Batch C-2: two-tier grouped v2 gradebook grid, batch draft
 * PUT endpoint with optimistic row_version 409 handling, item-level correction
 * modal & reviewer diff view (with Program Head masking intact), optional
 * student item-breakdown flag (default OFF), and v2 formula editor guard.
 */
class ExcelGradebookC2Test extends E1TestCase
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
     * @return array{instructor: User, student: User, sectionId: int, enrollmentId: int, formulaId: int, enrollment2Id: int, student2: User}
     */
    private function buildV2MultiStudentSection(): array
    {
        $ctx = $this->buildSection(withFormula: false);
        $def = $this->v2Definition(1);

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/sections/'.$ctx['sectionId'].'/formulas', [
                'formula_name' => 'C2 Multi-Item Formula',
                'definition_json' => json_encode($def, JSON_THROW_ON_ERROR),
            ])
            ->assertRedirect('/instructor/sections/'.$ctx['sectionId'].'/formulas');

        $formulaId = (int) DB::table('grade_formula_versions')
            ->where('section_id', $ctx['sectionId'])
            ->value('formula_version_id');

        $student2 = User::factory()->create([
            'role_code' => 'STUDENT',
            'display_name' => 'Maria Clara Synthetic',
            'student_number' => 'SN-C2-'.substr(uniqid(), -5),
        ]);

        $enrollment2Id = (int) DB::table('enrollments')->insertGetId([
            'section_id' => $ctx['sectionId'],
            'student_user_id' => $student2->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $ctx['instructor']->user_id,
        ]);

        $studentId = (int) DB::table('enrollments')->where('enrollment_id', $ctx['enrollmentId'])->value('student_user_id');
        $student = User::findOrFail($studentId);

        return [
            'instructor' => $ctx['instructor'],
            'student' => $student,
            'sectionId' => $ctx['sectionId'],
            'enrollmentId' => $ctx['enrollmentId'],
            'formulaId' => $formulaId,
            'student2' => $student2,
            'enrollment2Id' => $enrollment2Id,
        ];
    }

    private function rowVersionHex(int $entryId): string
    {
        $raw = (string) DB::selectOne(
            'SELECT row_version FROM dbo.grade_entries WHERE grade_entry_id = ?',
            [$entryId]
        )->row_version;

        return '0x'.bin2hex($raw);
    }

    public function test_v2_gradebook_renders_two_tier_grouped_grid_and_replaces_pending_banner(): void
    {
        $ctx = $this->buildV2MultiStudentSection();

        $response = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook');

        $response->assertOk();
        $response->assertDontSee('data-v2-formula-pending', false);
        $response->assertSee('data-gradebook-grid', false);
        $response->assertSee('data-category-toggle="QUIZZES"', false);
        $response->assertSee('data-category-toggle="OUTPUTS"', false);
        $response->assertSee('data-category-toggle="EXAMS"', false);
        $response->assertSee('data-fill-ungraded', false);
        $response->assertSee('data-fill-down', false);
        $response->assertSee('data-mobile-category-tabs', false);
        $response->assertSee('Q1', false);
        $response->assertSee('Q2', false);
        $response->assertSee('FINAL', false);
        $response->assertSee('data-gradebook-config', false);
        $response->assertSee('batch_draft_url', false);
        $response->assertSee('\/drafts\/batch', false);
    }

    public function test_single_row_ajax_draft_returns_json_with_row_version_and_rejects_stale_token(): void
    {
        $ctx = $this->buildV2MultiStudentSection();

        $first = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft', [
                'mark_type' => 'NUMERIC',
                'row_version_hex' => '',
                'items' => [
                    'QUIZZES' => [
                        'Q1' => ['status' => 'SCORED', 'score' => '18.00'],
                        'Q2' => ['status' => 'MISSING'],
                    ],
                ],
            ]);

        $first->assertOk();
        $first->assertJson(['saved' => true, 'entry_state' => 'DRAFT']);
        $token1 = (string) $first->json('row_version_hex');
        $this->assertMatchesRegularExpression('/^0x[0-9a-f]{16}$/i', $token1);
        $this->assertNull($first->json('percentage_raw'));

        $entryId = (int) $first->json('grade_entry_id');

        // Stale empty token (pretending no draft existed) must fail with 409.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/enrollments/'.$ctx['enrollmentId'].'/grade-draft', [
                'mark_type' => 'NUMERIC',
                'row_version_hex' => '',
                'items' => [
                    'QUIZZES' => [
                        'Q1' => ['status' => 'SCORED', 'score' => '5.00'],
                    ],
                ],
            ])
            ->assertStatus(409)
            ->assertJson(['conflict' => true]);

        // Valid update using current token succeeds and advances row_version_hex.
        $second = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/grade-entries/'.$entryId, [
                'mark_type' => 'NUMERIC',
                'row_version_hex' => $token1,
                'items' => [
                    'QUIZZES' => [
                        'Q1' => ['status' => 'SCORED', 'score' => '18.00'],
                        'Q2' => ['status' => 'EXCUSED', 'score' => null, 'note' => 'Clinic note'],
                    ],
                    'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']],
                    'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']],
                ],
            ]);

        $second->assertOk();
        $second->assertJson([
            'saved' => true,
            'percentage_raw' => '86.00000000',
            'percentage_normalized' => '86.0',
            'seait_grade' => '2.1',
        ]);
        $token2 = (string) $second->json('row_version_hex');
        $this->assertNotSame($token1, $token2);

        // Re-sending stale token1 must fail with 409 and preserve Q1=18.00.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/grade-entries/'.$entryId, [
                'mark_type' => 'NUMERIC',
                'row_version_hex' => $token1,
                'items' => [
                    'QUIZZES' => [
                        'Q1' => ['status' => 'SCORED', 'score' => '1.00'],
                        'Q2' => ['status' => 'SCORED', 'score' => '1.00'],
                    ],
                    'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '1.00']],
                    'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '1.00']],
                ],
            ])
            ->assertStatus(409)
            ->assertJson(['conflict' => true]);

        $stored = json_decode((string) DB::table('grade_entries')->where('grade_entry_id', $entryId)->value('component_scores_json'), true);
        $this->assertSame('18.00', $stored['categories']['QUIZZES']['items']['Q1']['score']);
    }

    public function test_batch_draft_endpoint_saves_multiple_rows_atomically_and_blocks_conflicts_and_authz(): void
    {
        $ctx = $this->buildV2MultiStudentSection();

        $batch = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    [
                        'enrollment_id' => $ctx['enrollmentId'],
                        'mark_type' => 'NUMERIC',
                        'row_version_hex' => '',
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '20.00'],
                                'Q2' => ['status' => 'SCORED', 'score' => '30.00'],
                            ],
                            'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '50.00']],
                            'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '90.00']],
                        ],
                    ],
                    [
                        'enrollment_id' => $ctx['enrollment2Id'],
                        'mark_type' => 'NUMERIC',
                        'row_version_hex' => '',
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '10.00'],
                                'Q2' => ['status' => 'MISSING'],
                            ],
                        ],
                    ],
                ],
            ]);

        $batch->assertOk();
        $batch->assertJsonCount(2, 'rows');
        $rows = $batch->json('rows');
        $this->assertSame('96.00000000', $rows[0]['percentage_raw']);
        $this->assertNull($rows[1]['percentage_raw']);

        $tokenRow1 = (string) $rows[0]['row_version_hex'];

        // Second student is saved with a stale conflict on row 1: atomic rollback must preserve row 1 and row 2!
        $conflict = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    [
                        'enrollment_id' => $ctx['enrollment2Id'],
                        'mark_type' => 'NUMERIC',
                        'row_version_hex' => (string) $rows[1]['row_version_hex'],
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '19.00'],
                                'Q2' => ['status' => 'SCORED', 'score' => '25.00'],
                            ],
                            'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']],
                            'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '85.00']],
                        ],
                    ],
                    [
                        'enrollment_id' => $ctx['enrollmentId'],
                        'mark_type' => 'NUMERIC',
                        'row_version_hex' => '0x0000000000000001',
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '1.00'],
                            ],
                        ],
                    ],
                ],
            ]);

        $conflict->assertStatus(409);
        $conflict->assertJson(['conflict' => true]);

        // Row 2 must still be partial/NULL because the batch rolled back atomically.
        $entry2 = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollment2Id'])->first();
        $this->assertNull($entry2->percentage_raw);
        $this->assertSame($tokenRow1, $this->rowVersionHex((int) $rows[0]['grade_entry_id']));

        // Another instructor cannot call batch save.
        $other = User::factory()->create(['role_code' => 'INSTRUCTOR', 'two_factor_confirmed_at' => now()]);
        $this->actingAs($other)->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    ['enrollment_id' => $ctx['enrollmentId'], 'mark_type' => 'INC'],
                ],
            ])
            ->assertForbidden();

        // Cross-section enrollment must be rejected with 422.
        $otherCtx = $this->buildSection(withFormula: false);
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    ['enrollment_id' => $otherCtx['enrollmentId'], 'mark_type' => 'INC'],
                ],
            ])
            ->assertStatus(422);

        // Over-max item score rejected with 422.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    [
                        'enrollment_id' => $ctx['enrollmentId'],
                        'mark_type' => 'NUMERIC',
                        'row_version_hex' => $tokenRow1,
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '99.00'],
                            ],
                        ],
                    ],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_item_level_correction_modal_and_diff_view_preserve_program_head_masking(): void
    {
        $ctx = $this->buildV2MultiStudentSection();

        $deptId = (int) DB::table('class_sections')->where('section_id', $ctx['sectionId'])->value('department_id');
        $ph = User::factory()->create(['role_code' => 'PROGRAM_HEAD', 'department_id' => $deptId, 'two_factor_confirmed_at' => now()]);
        DB::table('class_sections')->where('section_id', $ctx['sectionId'])->update([
            'program_head_user_id' => $ph->user_id,
        ]);

        // Save complete drafts for both students and submit.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    [
                        'enrollment_id' => $ctx['enrollmentId'],
                        'mark_type' => 'NUMERIC',
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '15.00'],
                                'Q2' => ['status' => 'EXCUSED', 'score' => null, 'note' => 'Private medical reason'],
                            ],
                            'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '40.00']],
                            'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']],
                        ],
                    ],
                    [
                        'enrollment_id' => $ctx['enrollment2Id'],
                        'mark_type' => 'NUMERIC',
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '18.00'],
                                'Q2' => ['status' => 'SCORED', 'score' => '27.00'],
                            ],
                            'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']],
                            'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '90.00']],
                        ],
                    ],
                ],
            ])->assertOk();

        $this->assertSame(2, $this->submitViaService($ctx['instructor'], $ctx['sectionId']));

        // Locked batch save must return 409.
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    ['enrollment_id' => $ctx['enrollmentId'], 'mark_type' => 'INC'],
                ],
            ])
            ->assertStatus(409);

        // Gradebook correction modal renders item-level inputs pre-filled with current values.
        $gb = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook');
        $gb->assertOk();
        $gb->assertSee('data-section-locked', false);
        $gb->assertSee('items[QUIZZES][Q1][score]', false);
        $gb->assertSee('value="15.00"', false);
        $gb->assertSee('EXCUSED', false);

        // Submit correction updating Q1 from 15.00 to 19.00.
        $entryId = (int) DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->value('grade_entry_id');
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entryId.'/change-requests', [
                'reason_code' => 'CLERICAL_ERROR',
                'reason_text' => 'Quiz 1 transmittal typo corrected.',
                'evidence_reference' => 'Quiz 1 sheet #14',
                'mark_type' => 'NUMERIC',
                'items' => [
                    'QUIZZES' => [
                        'Q1' => ['status' => 'SCORED', 'score' => '19.00'],
                        'Q2' => ['status' => 'EXCUSED', 'score' => null, 'note' => 'Private medical reason'],
                    ],
                    'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '40.00']],
                    'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']],
                ],
            ])
            ->assertRedirect();

        $changeId = (int) DB::table('grade_change_requests')->where('grade_entry_id', $entryId)->value('change_request_id');

        // Program Head views change detail: sees item diff AND remains masked.
        $show = $this->actingAs($ph)->withSession($this->activeSession())
            ->get('/changes/'.$changeId);
        $show->assertOk();
        $show->assertSee('data-score-diff', false);
        $show->assertSee('Quiz 1', false);
        $show->assertSee('15.00', false);
        $show->assertSee('19.00', false);
        $show->assertDontSee((string) $ctx['student']->display_name, false);
        $show->assertSee('data-privacy-mask-note', false);
    }

    public function test_student_item_breakdown_flag_defaults_off_and_hides_internal_notes_when_enabled(): void
    {
        $ctx = $this->buildV2MultiStudentSection();

        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/sections/'.$ctx['sectionId'].'/drafts/batch', [
                'rows' => [
                    [
                        'enrollment_id' => $ctx['enrollmentId'],
                        'mark_type' => 'NUMERIC',
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '18.00'],
                                'Q2' => ['status' => 'EXCUSED', 'score' => null, 'note' => 'Confidential medical excuse'],
                            ],
                            'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '45.00']],
                            'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '80.00']],
                        ],
                    ],
                    [
                        'enrollment_id' => $ctx['enrollment2Id'],
                        'mark_type' => 'NUMERIC',
                        'items' => [
                            'QUIZZES' => [
                                'Q1' => ['status' => 'SCORED', 'score' => '12.00'],
                                'Q2' => ['status' => 'SCORED', 'score' => '24.00'],
                            ],
                            'OUTPUTS' => ['O1' => ['status' => 'SCORED', 'score' => '40.00']],
                            'EXAMS' => ['FINAL' => ['status' => 'SCORED', 'score' => '75.00']],
                        ],
                    ],
                ],
            ])->assertOk();

        $this->submitViaService($ctx['instructor'], $ctx['sectionId']);

        $entryId = (int) DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->value('grade_entry_id');
        $otherEntryId = (int) DB::table('grade_entries')->where('enrollment_id', $ctx['enrollment2Id'])->value('grade_entry_id');

        // Default config MUST be false.
        $this->assertFalse((bool) config('bakas.gradebook.student_item_breakdown_visible'));

        // Flag OFF: no item codes/scores rendered.
        $off = $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades/'.$entryId.'/history');
        $off->assertOk();
        $off->assertDontSee('data-student-item-breakdown', false);
        $off->assertDontSee('Quiz 1', false);

        // Flag ON: own submitted item breakdown visible, internal excuse note NEVER exposed!
        config(['bakas.gradebook.student_item_breakdown_visible' => true]);
        $on = $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades/'.$entryId.'/history');
        $on->assertOk();
        $on->assertSee('data-student-item-breakdown', false);
        $on->assertSee('Quiz 1', false);
        $on->assertSee('18.00', false);
        $on->assertSee('Excused', false);
        $on->assertDontSee('Confidential medical excuse', false);

        // Cross-student access remains blocked.
        $this->actingAs($ctx['student'])->withSession($this->activeSession())
            ->get('/student/grades/'.$otherEntryId.'/history')
            ->assertForbidden();
    }

    public function test_formulas_page_guards_editable_v2_formula_from_v1_editor_overwrite(): void
    {
        $ctx = $this->buildV2MultiStudentSection();

        $page = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/formulas');

        $page->assertOk();
        $page->assertSee('data-v2-formula-readonly', false);
        $page->assertSee('WEIGHTED_COMPONENTS_V2', false);

        // Patching the existing v2 formula via JSON preserves V2 cleanly.
        $updated = $this->v2Definition(1);
        $updated['components'][0]['items'][] = ['code' => 'Q3', 'label' => 'Quiz 3', 'maximum_score' => '50.00'];
        $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->patch('/instructor/formula-versions/'.$ctx['formulaId'], [
                'formula_name' => 'C2 Updated V2',
                'definition_json' => CanonicalJson::encode($updated),
            ])
            ->assertRedirect();

        $row = DB::table('grade_formula_versions')->where('formula_version_id', $ctx['formulaId'])->first();
        $decoded = json_decode((string) $row->definition_json, true);
        $this->assertSame(FormulaEngine::FORMULA_TYPE_V2, $decoded['formula_type']);
        $this->assertCount(3, $decoded['components'][0]['items']);
    }
}
