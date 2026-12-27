<?php

namespace Tests\Feature\Security;

use App\Support\Grades\FormulaEngine;
use Illuminate\Support\Facades\DB;

class FormulaActivationE1Test extends E1TestCase
{
    public function test_activating_a_formula_deactivates_other_versions_for_the_same_section_atomically(): void
    {
        $ctx = $this->buildSection(false);
        $engine = app(FormulaEngine::class);

        $save = function (?int $formulaId, int $versionNo, array $definition) use ($ctx, $engine) {
            DB::transaction(function () use ($ctx, $engine, $formulaId, $versionNo, $definition): void {
                DB::select(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveGradeFormula
                        @actor_user_id = ?, @section_id = ?, @version_no = ?, @formula_name = ?, @definition_json = ?,
                        @definition_hash_hex = ?, @effective_at_utc = ?, @is_active = 1, @formula_version_id = @id OUTPUT;
                     SELECT @id AS formula_version_id;',
                    [
                        $formulaId,
                        $ctx['instructor']->user_id,
                        $ctx['sectionId'],
                        $versionNo,
                        'Version '.$versionNo,
                        $engine->canonicalJson($definition),
                        $engine->definitionHashHex($definition),
                        now('UTC')->format('Y-m-d H:i:s'),
                    ]
                );
            });
        };

        $save(null, 1, $this->definition());
        $v1 = (int) DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->where('version_no', 1)->value('formula_version_id');

        $v2Definition = $this->definition();
        $v2Definition['version'] = 2;
        $save(null, 2, $v2Definition);
        $v2 = (int) DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->where('version_no', 2)->value('formula_version_id');

        $this->assertSame(1, DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->where('is_active', 1)->count());
        $this->assertSame(0, (int) DB::table('grade_formula_versions')->where('formula_version_id', $v1)->value('is_active'));
        $this->assertSame(1, (int) DB::table('grade_formula_versions')->where('formula_version_id', $v2)->value('is_active'));

        // Re-activating v1 deactivates v2 in the same transaction.
        $v1Definition = $this->definition();
        $v1Definition['components'][0]['label'] = 'Quizzes';
        $save($v1, 1, $v1Definition);

        $this->assertSame(1, DB::table('grade_formula_versions')->where('section_id', $ctx['sectionId'])->where('is_active', 1)->count());
        $this->assertSame(1, (int) DB::table('grade_formula_versions')->where('formula_version_id', $v1)->value('is_active'));
        $this->assertSame(0, (int) DB::table('grade_formula_versions')->where('formula_version_id', $v2)->value('is_active'));
    }

    public function test_formula_locked_timestamp_and_page_lock_state_follow_draft_reference(): void
    {
        $ctx = $this->buildSection();
        $this->assertNull(DB::table('grade_formula_versions')->where('formula_version_id', $ctx['formulaId'])->value('locked_at_utc'));

        $this->saveDraftViaHttp($ctx['instructor'], $ctx['sectionId'], $ctx['enrollmentId'])->assertRedirect();

        $locked = DB::table('grade_formula_versions')->where('formula_version_id', $ctx['formulaId'])->value('locked_at_utc');
        $this->assertNotNull($locked);

        $page = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/formulas');
        $page->assertOk();
        $page->assertSeeText('Locked');
        $page->assertDontSee(route('instructor.formula-versions.update', $ctx['formulaId']), false);
        $page->assertDontSeeText('Save version');
    }
}
