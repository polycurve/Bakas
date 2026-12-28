<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class FormulaSubmissionE1Test extends E1TestCase
{
    public function test_submission_recomputes_from_component_scores_and_fails_closed_on_tampered_percentage(): void
    {
        $ctx = $this->buildSection();
        $this->saveDraftViaHttp($ctx['instructor'], $ctx['sectionId'], $ctx['enrollmentId'])->assertRedirect();

        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->assertSame('89.00000000', (string) $entry->percentage_raw);

        DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->update([
            'percentage_raw' => '99.00000000',
            'percentage_normalized' => '99.0',
            'seait_grade' => '1.0',
        ]);

        try {
            $this->submitViaService($ctx['instructor'], $ctx['sectionId']);
            $this->fail('Expected tampered percentages to be rejected by submission recomputation.');
        } catch (Throwable $e) {
            $this->assertTrue(
                str_contains($e->getMessage(), 'recomput') || str_contains($e->getMessage(), 'formula') || str_contains($e->getMessage(), 'draft'),
                'Unexpected rejection message: '.$e->getMessage()
            );
        }

        $fresh = DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->first();
        $this->assertSame('DRAFT', $fresh->entry_state);
        $this->assertSame(0, DB::table('grade_ledger')->count());

        // Restoring consistent values lets the same sheet submit.
        DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->update([
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
        ]);
        $this->assertSame(1, $this->submitViaService($ctx['instructor'], $ctx['sectionId']));
    }

    public function test_post_submission_section_is_locked_against_draft_autosave_and_correction_flow_still_works(): void
    {
        $ctx = $this->buildSection();
        $this->saveDraftViaHttp($ctx['instructor'], $ctx['sectionId'], $ctx['enrollmentId'])->assertRedirect();
        $entry = DB::table('grade_entries')->where('enrollment_id', $ctx['enrollmentId'])->first();
        $this->submitViaService($ctx['instructor'], $ctx['sectionId']);

        // Normal form save after submission is rejected, leaving values/ledger untouched.
        $after = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())->put(
            '/instructor/grade-entries/'.$entry->grade_entry_id,
            ['mark_type' => 'NUMERIC', 'scores' => ['QUIZZES' => '100', 'OUTPUTS' => '100', 'EXAMS' => '100']]
        );
        $after->assertSessionHasErrors('scores');
        $this->assertSame('SUBMITTED', DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->value('entry_state'));
        $this->assertSame('89.00000000', (string) DB::table('grade_entries')->where('grade_entry_id', $entry->grade_entry_id)->value('percentage_raw'));
        $this->assertSame(1, DB::table('grade_ledger')->count());

        // U-3 autosave (XHR JSON) gets a clean 422 with an error message, not a silent success/500.
        $autosave = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->putJson('/instructor/grade-entries/'.$entry->grade_entry_id, [
                'mark_type' => 'NUMERIC',
                'scores' => ['QUIZZES' => '100', 'OUTPUTS' => '100', 'EXAMS' => '100'],
            ]);
        $autosave->assertStatus(422);
        $autosave->assertJsonStructure(['message', 'errors' => ['scores']]);

        // A newly enrolled student cannot receive a draft after the section was submitted.
        $lateStudent = User::factory()->create(['role_code' => 'STUDENT']);
        $lateEnrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $ctx['sectionId'],
            'student_user_id' => $lateStudent->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $ctx['instructor']->user_id,
        ]);
        $late = $this->saveDraftViaHttp($ctx['instructor'], $ctx['sectionId'], $lateEnrollmentId);
        $late->assertSessionHasErrors('scores');
        $this->assertSame(0, DB::table('grade_entries')->where('enrollment_id', $lateEnrollmentId)->count());

        // Gradebook UI shows the locked state and autosave JS surfaces 422 messages.
        $gradebook = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook');
        $gradebook->assertOk();
        $gradebook->assertSee('data-section-locked', false);
        $gradebook->assertSeeText('submitted and locked');
        $this->assertStringContainsString('errors', (string) file_get_contents(resource_path('js/gradebook.js')));
        $this->assertStringContainsString("Couldn't save", (string) file_get_contents(resource_path('js/gradebook.js')));

        // Correction workflow still accepts a request on the locked SUBMITTED entry.
        $correction = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->post('/instructor/grade-entries/'.$entry->grade_entry_id.'/change-requests', [
                'reason_code' => 'COMPUTATION_ERROR',
                'reason_text' => 'Synthetic correction after submission.',
                'mark_type' => 'NUMERIC',
                'scores' => ['QUIZZES' => '95', 'OUTPUTS' => '95', 'EXAMS' => '95'],
                'evidence_reference' => 'Synthetic evidence reference',
            ]);
        $correction->assertRedirect(route('instructor.sections.gradebook', $ctx['sectionId']));
        $this->assertSame(1, DB::table('grade_change_requests')->where('grade_entry_id', $entry->grade_entry_id)->count());
    }
}
