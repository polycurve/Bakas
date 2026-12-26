<?php

namespace Tests\Feature\Security;

use App\Support\Ledger\LedgerVerifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use DatabaseMigrations;

    public function test_seeder_target_allowlist_policy(): void
    {
        $this->assertTrue(DatabaseSeeder::targetIsAllowed('testing', 'bakas_test'));
        $this->assertTrue(DatabaseSeeder::targetIsAllowed('local', 'bakas_demo', 'bakas_demo, other_demo'));

        $this->assertFalse(DatabaseSeeder::targetIsAllowed('production', 'bakas_test'));
        $this->assertFalse(DatabaseSeeder::targetIsAllowed('prod', 'bakas_test'));
        $this->assertFalse(DatabaseSeeder::targetIsAllowed('staging', 'bakas_test'));
        $this->assertFalse(DatabaseSeeder::targetIsAllowed('testing', 'bakas'));
        $this->assertFalse(DatabaseSeeder::targetIsAllowed('local', 'bakas_prod', 'bakas_prod'));
        $this->assertFalse(DatabaseSeeder::targetIsAllowed('production', 'bakas_demo', 'bakas_demo'));
    }

    public function test_seeder_refuses_production_like_environments(): void
    {
        $this->app['env'] = 'production';

        try {
            (new DatabaseSeeder)->run();
            $this->fail('Seeder must refuse a production environment.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Refusing to seed synthetic demo data', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_seeder_is_idempotent_and_creates_submitted_grades_and_issued_slip(): void
    {
        $this->seed(DatabaseSeeder::class);

        $counts = $this->demoCounts();

        $this->assertSame(9, $counts['users']);
        $this->assertSame(2, $counts['departments']);
        $this->assertSame(1, $counts['terms']);
        $this->assertSame(2, $counts['subjects']);
        $this->assertSame(2, $counts['sections']);
        $this->assertSame(3, $counts['enrollments']);
        $this->assertSame(2, $counts['formulas']);
        $this->assertSame(3, $counts['grade_entries']);
        $this->assertSame(2, $counts['submitted_entries']);
        $this->assertSame(1, $counts['draft_entries']);
        $this->assertSame(1, $counts['slips']);
        $this->assertSame(1, $counts['valid_slips']);
        $this->assertSame(3, $counts['ledger_events']);

        $grade = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('users as u', 'u.user_id', '=', 'e.student_user_id')
            ->where('u.email', 'demo-student@bakas.test')
            ->where('s.section_code', 'DEMO-IT-1A')
            ->first(['ge.entry_state', 'ge.percentage_normalized', 'ge.seait_grade']);

        $this->assertNotNull($grade);
        $this->assertSame('SUBMITTED', $grade->entry_state);
        $this->assertSame('89.0', (string) $grade->percentage_normalized);
        $this->assertSame('1.9', (string) $grade->seait_grade);

        $draft = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('users as u', 'u.user_id', '=', 'e.student_user_id')
            ->where('u.email', 'demo-student@bakas.test')
            ->where('s.section_code', 'DEMO-CS-1A')
            ->value('ge.entry_state');

        $this->assertSame('DRAFT', $draft);

        $report = app(LedgerVerifier::class)->report();
        $this->assertTrue($report['valid'], implode(' | ', $report['chain']['errors']));
        $this->assertSame(3, $report['chain']['events_checked']);
        $this->assertSame([], $report['reconciliation']['mismatches']);
        $this->assertSame([], $report['slip_reconciliation']['mismatches']);

        // Second run: identical counts (idempotent) and no extra ledger events.
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($counts, $this->demoCounts());

        $this->assertDatabaseHas('grade_slips', ['slip_status' => 'VALID']);
        $this->assertDatabaseHas('users', ['email' => 'demo-student@bakas.test', 'role_code' => 'STUDENT']);
        $this->assertDatabaseHas('users', ['email' => 'demo-admin@bakas.test', 'role_code' => 'ADMINISTRATOR']);
    }

    /**
     * @return array<string, int>
     */
    private function demoCounts(): array
    {
        return [
            'users' => (int) DB::table('users')->count(),
            'departments' => (int) DB::table('academic_departments')->count(),
            'terms' => (int) DB::table('academic_terms')->count(),
            'subjects' => (int) DB::table('subjects')->count(),
            'sections' => (int) DB::table('class_sections')->count(),
            'enrollments' => (int) DB::table('enrollments')->count(),
            'formulas' => (int) DB::table('grade_formula_versions')->count(),
            'grade_entries' => (int) DB::table('grade_entries')->count(),
            'submitted_entries' => (int) DB::table('grade_entries')->where('entry_state', 'SUBMITTED')->count(),
            'draft_entries' => (int) DB::table('grade_entries')->where('entry_state', 'DRAFT')->count(),
            'slips' => (int) DB::table('grade_slips')->count(),
            'valid_slips' => (int) DB::table('grade_slips')->where('slip_status', 'VALID')->count(),
            'ledger_events' => (int) DB::table('grade_ledger')->count(),
        ];
    }
}
