<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Grades\FormulaEngine;
use App\Support\Grades\GradeConverter;
use App\Support\Ledger\GradeSubmissionService;
use App\Support\Slips\SlipService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

/**
 * Idempotent synthetic demo dataset for BAKAS (bakas_test or an explicitly
 * allowlisted dev database only). Never runs against production-like
 * environments or non-allowlisted databases.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public const DEMO_PASSWORD = 'Demo-Pass-2026!';

    public const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    /**
     * @var array<int, string>
     */
    private const DEFAULT_ALLOWED_DATABASES = ['bakas_test'];

    /**
     * @var array<int, string>
     */
    private const PRODUCTION_LIKE_ENVIRONMENTS = ['production', 'prod', 'staging', 'live'];

    public static function targetIsAllowed(string $environment, string $database, string $allowlist = ''): bool
    {
        $env = strtolower(trim($environment));

        if (in_array($env, self::PRODUCTION_LIKE_ENVIRONMENTS, true)) {
            return false;
        }

        $db = strtolower(trim($database));

        if ($db === '' || str_contains($db, 'prod')) {
            return false;
        }

        if (in_array($db, self::DEFAULT_ALLOWED_DATABASES, true)) {
            return true;
        }

        $allowed = array_filter(array_map(
            static fn (string $value): string => strtolower(trim($value)),
            explode(',', $allowlist)
        ));

        return in_array($db, $allowed, true);
    }

    public function run(): void
    {
        $environment = (string) app()->environment();
        $database = (string) (DB::selectOne('SELECT DB_NAME() AS name')->name ?? '');
        $allowlist = (string) env('BAKAS_DEMO_SEED_ALLOWED_DATABASES', '');

        if (! self::targetIsAllowed($environment, $database, $allowlist)) {
            throw new RuntimeException(
                "Refusing to seed synthetic demo data: environment [{$environment}] / database [{$database}] is not an allowlisted synthetic target. Only bakas_test or databases explicitly listed in BAKAS_DEMO_SEED_ALLOWED_DATABASES may be seeded."
            );
        }

        $ledgerKey = config('bakas.ledger.keys.v1');
        $slipKey = config('bakas.slips.keys.v1');

        if (! is_string($ledgerKey) || strlen($ledgerKey) < 32 || ! is_string($slipKey) || strlen($slipKey) < 32) {
            throw new RuntimeException(
                'Refusing to seed synthetic demo data: configure LEDGER_HMAC_KEY_V1 and SLIP_SIGNING_KEY_V1 (at least 32 characters) before seeding.'
            );
        }

        $now = Carbon::now('UTC');
        $passwordHash = Hash::make(self::DEMO_PASSWORD);
        $totpCipher = Crypt::encryptString(self::TOTP_SECRET);

        $admin = $this->ensureUser('ADMINISTRATOR', 'demo-admin@bakas.test', 'Demo Administrator', $passwordHash, $totpCipher, $now);
        $registrar = $this->ensureUser('REGISTRAR', 'demo-registrar@bakas.test', 'Demo Registrar', $passwordHash, $totpCipher, $now);
        $instructor = $this->ensureUser('INSTRUCTOR', 'demo-instructor@bakas.test', 'Demo Instructor', $passwordHash, $totpCipher, $now);
        $programHead = $this->ensureUser('PROGRAM_HEAD', 'demo-ph@bakas.test', 'Demo Program Head', $passwordHash, $totpCipher, $now);
        $collegeDean = $this->ensureUser('COLLEGE_DEAN', 'demo-dean@bakas.test', 'Demo College Dean', $passwordHash, $totpCipher, $now);
        $vpaa = $this->ensureUser('VPAA', 'demo-vpaa@bakas.test', 'Demo VPAA', $passwordHash, $totpCipher, $now);
        $auditor = $this->ensureUser('AUDITOR', 'demo-auditor@bakas.test', 'Demo Auditor', $passwordHash, $totpCipher, $now);
        $student = $this->ensureUser('STUDENT', 'demo-student@bakas.test', 'Demo Student', $passwordHash, null, $now, ['student_number' => 'DEMO-2026-001']);
        $studentTwo = $this->ensureUser('STUDENT', 'demo-student2@bakas.test', 'Demo Student Two', $passwordHash, null, $now, ['student_number' => 'DEMO-2026-002']);

        $departments = [
            'it' => $this->ensureDepartment('DEMO-IT', 'Department of Information Technology', 'College of Computer Studies'),
            'cs' => $this->ensureDepartment('DEMO-CS', 'Department of Computer Science', 'College of Computer Studies'),
        ];

        // Link the Program Head / College Dean to the IT department for queue fallback demos.
        DB::table('users')->where('user_id', $programHead->user_id)->update(['department_id' => $departments['it']]);
        DB::table('users')->where('user_id', $collegeDean->user_id)->update(['department_id' => $departments['it']]);

        $termId = $this->ensureTerm('2026-2027-1S', '2026-2027', 'First Semester', '2026-08-17', '2026-12-18', (int) $registrar->user_id);

        $subjectIt = $this->ensureSubject($departments['it'], 'IT101', 'Introduction to Computing', '3.00');
        $subjectCs = $this->ensureSubject($departments['cs'], 'CS101', 'Programming Fundamentals', '3.00');

        $deadline = $now->copy()->addDays(14)->format('Y-m-d H:i:s');
        $cutoff = $now->copy()->addDays(28)->format('Y-m-d H:i:s');

        $submittedSection = $this->ensureSection(
            $termId, $subjectIt, $departments['it'], 'DEMO-IT-1A',
            (int) $instructor->user_id, (int) $programHead->user_id, (int) $collegeDean->user_id,
            $deadline, $cutoff, (int) $registrar->user_id
        );
        $draftSection = $this->ensureSection(
            $termId, $subjectCs, $departments['cs'], 'DEMO-CS-1A',
            (int) $instructor->user_id, (int) $programHead->user_id, (int) $collegeDean->user_id,
            $deadline, $cutoff, (int) $registrar->user_id
        );

        $submittedEnrollmentOne = $this->ensureEnrollment($submittedSection, (int) $student->user_id, (int) $registrar->user_id);
        $submittedEnrollmentTwo = $this->ensureEnrollment($submittedSection, (int) $studentTwo->user_id, (int) $registrar->user_id);
        $draftEnrollment = $this->ensureEnrollment($draftSection, (int) $student->user_id, (int) $registrar->user_id);

        $submittedFormula = $this->ensureFormula($submittedSection, (int) $instructor->user_id, 'Demo IT101 Final Grade');
        $draftFormula = $this->ensureFormula($draftSection, (int) $instructor->user_id, 'Demo CS101 Final Grade');

        // Draft section: keep per-row DRAFT entries for the gradebook demo.
        $this->ensureDraftEntry($draftEnrollment, $draftFormula, '80.00');
        $this->ensureDraftEntry($submittedEnrollmentOne, $submittedFormula, '89.00');
        $this->ensureDraftEntry($submittedEnrollmentTwo, $submittedFormula, '92.00');

        // Submitted section: seal the DRAFT entries through the real attestation + TOTP service.
        $alreadySubmitted = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->where('e.section_id', $submittedSection)
            ->where('ge.entry_state', 'SUBMITTED')
            ->exists();

        if (! $alreadySubmitted) {
            $google2fa = app(Google2FA::class);
            $totpCode = (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());

            app(GradeSubmissionService::class)->submit(
                $instructor,
                $submittedSection,
                'Demo attestation: synthetic grades submitted for the BAKAS walkthrough.',
                $totpCode
            );
        }

        // One issued grade slip (VALID) for the demo student's term.
        $slips = app(SlipService::class);
        $existingSlip = DB::table('grade_slips')
            ->where('student_user_id', $student->user_id)
            ->where('term_id', $termId)
            ->where('slip_status', 'VALID')
            ->first();

        $verifyUrl = null;

        if ($existingSlip === null) {
            $issued = $slips->issue($registrar, (int) $student->user_id, $termId);
            $verifyUrl = $issued['verify_url'];
        }

        if ($this->command !== null) {
            $this->command->info('BAKAS synthetic demo dataset seeded');
            $this->command->info('Demo accounts (synthetic password: '.self::DEMO_PASSWORD.'): '.implode(', ', [
                'demo-admin@bakas.test (ADMINISTRATOR)',
                'demo-registrar@bakas.test (REGISTRAR)',
                'demo-instructor@bakas.test (INSTRUCTOR)',
                'demo-ph@bakas.test (PROGRAM_HEAD)',
                'demo-dean@bakas.test (COLLEGE_DEAN)',
                'demo-vpaa@bakas.test (VPAA)',
                'demo-auditor@bakas.test (AUDITOR)',
                'demo-student@bakas.test (STUDENT)',
            ]));
            $this->command->info('Staff TOTP demo secret: '.self::TOTP_SECRET.' (synthetic demo only)');

            if ($verifyUrl !== null) {
                $this->command->info('One-time grade-slip verification URL: '.$verifyUrl);
            } else {
                $this->command->info('A VALID grade slip already exists; issue a new slip in the Registrar UI for a fresh verification link.');
            }

            $this->command->info('Demo result: 2 departments, 1 term, 2 subjects, 2 sections, 3 enrollments, 2 formula versions, 2 submitted grades (IT101: 89.0 -> 1.9; 92.0 -> 1.4), 1 draft grade (CS101), 1 issued slip.');
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function ensureUser(
        string $role,
        string $email,
        string $displayName,
        string $passwordHash,
        ?string $totpCipher,
        Carbon $now,
        array $extra = [],
    ): User {
        $existing = DB::table('users')->where('email', $email)->first();
        $staff = $role !== 'STUDENT';

        if ($existing === null) {
            $attributes = array_merge([
                'person_key' => (string) Str::uuid(),
                'email' => $email,
                'display_name' => $displayName,
                'role_code' => $role,
                'password' => $passwordHash,
                'is_active' => 1,
                'must_change_password' => 0,
                'session_epoch' => 0,
                'two_factor_secret' => $staff ? $totpCipher : null,
                'two_factor_confirmed_at' => $staff ? $now->format('Y-m-d H:i:s') : null,
            ], $extra);

            $id = (int) DB::table('users')->insertGetId($attributes);
        } else {
            $id = (int) $existing->user_id;
            $updates = array_merge([
                'display_name' => $displayName,
                'role_code' => $role,
                'is_active' => 1,
                'must_change_password' => 0,
                'session_epoch' => 0,
                'updated_at_utc' => $now->format('Y-m-d H:i:s'),
            ], $extra);

            if ($staff && ($existing->two_factor_secret === null || $existing->two_factor_confirmed_at === null)) {
                $updates['two_factor_secret'] = $totpCipher;
                $updates['two_factor_confirmed_at'] = $now->format('Y-m-d H:i:s');
            }

            if (! Hash::check(self::DEMO_PASSWORD, (string) $existing->password)) {
                $updates['password'] = $passwordHash;
            }

            DB::table('users')->where('user_id', $id)->update($updates);
        }

        return User::query()->findOrFail($id);
    }

    private function ensureDepartment(string $code, string $name, string $college): int
    {
        $existing = DB::table('academic_departments')->where('department_code', $code)->first();

        if ($existing !== null) {
            return (int) $existing->department_id;
        }

        return (int) DB::table('academic_departments')->insertGetId([
            'department_code' => $code,
            'department_name' => $name,
            'college_name' => $college,
            'is_active' => 1,
        ]);
    }

    private function ensureTerm(string $termCode, string $year, string $semester, string $starts, string $ends, int $createdBy): int
    {
        $existing = DB::table('academic_terms')->where('term_code', $termCode)->first();

        if ($existing !== null) {
            return (int) $existing->term_id;
        }

        return (int) DB::table('academic_terms')->insertGetId([
            'term_code' => $termCode,
            'academic_year' => $year,
            'semester_name' => $semester,
            'starts_on' => $starts,
            'ends_on' => $ends,
            'term_status' => 'ACTIVE',
            'created_by' => $createdBy,
        ]);
    }

    private function ensureSubject(int $departmentId, string $code, string $title, string $units): int
    {
        $existing = DB::table('subjects')->where('department_id', $departmentId)->where('subject_code', $code)->first();

        if ($existing !== null) {
            return (int) $existing->subject_id;
        }

        return (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => $code,
            'subject_title' => $title,
            'units' => $units,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
    }

    private function ensureSection(
        int $termId,
        int $subjectId,
        int $departmentId,
        string $code,
        int $instructorId,
        int $programHeadId,
        int $collegeDeanId,
        string $deadline,
        string $cutoff,
        int $createdBy,
    ): int {
        $existing = DB::table('class_sections')->where('term_id', $termId)->where('section_code', $code)->first();

        if ($existing !== null) {
            return (int) $existing->section_id;
        }

        return (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => $code,
            'instructor_user_id' => $instructorId,
            'program_head_user_id' => $programHeadId,
            'college_dean_user_id' => $collegeDeanId,
            'grade_submission_deadline_utc' => $deadline,
            'late_change_cutoff_utc' => $cutoff,
            'section_status' => 'OPEN',
            'created_by' => $createdBy,
        ]);
    }

    private function ensureEnrollment(int $sectionId, int $studentId, int $createdBy): int
    {
        $existing = DB::table('enrollments')->where('section_id', $sectionId)->where('student_user_id', $studentId)->first();

        if ($existing !== null) {
            return (int) $existing->enrollment_id;
        }

        return (int) DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId,
            'student_user_id' => $studentId,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $createdBy,
        ]);
    }

    private function ensureFormula(int $sectionId, int $createdBy, string $name): int
    {
        $existing = DB::table('grade_formula_versions')->where('section_id', $sectionId)->where('version_no', 1)->first();

        if ($existing !== null) {
            return (int) $existing->formula_version_id;
        }

        $engine = app(FormulaEngine::class);
        $definition = $engine->buildDefinition(1, [
            ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100'],
        ]);

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, 1, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, 1)',
            [
                $sectionId,
                $name,
                $engine->canonicalJson($definition),
                $engine->definitionHashHex($definition),
                $createdBy,
                Carbon::now('UTC')->format('Y-m-d H:i:s'),
            ]
        );

        return (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->where('version_no', 1)->value('formula_version_id');
    }

    private function ensureDraftEntry(int $enrollmentId, int $formulaVersionId, string $score): int
    {
        $existing = DB::table('grade_entries')->where('enrollment_id', $enrollmentId)->first();

        if ($existing !== null) {
            return (int) $existing->grade_entry_id;
        }

        $formula = DB::table('grade_formula_versions')->where('formula_version_id', $formulaVersionId)->first();
        $definition = json_decode((string) ($formula->definition_json ?? ''), true);
        $definition = is_array($definition) ? $definition : [];

        $engine = app(FormulaEngine::class);
        $converter = app(GradeConverter::class);
        $scores = ['FINAL' => $score];
        $raw = $engine->rawPercentage($definition, $scores);
        $converted = $converter->convert($raw);

        return (int) DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'formula_version_id' => $formulaVersionId,
            'component_scores_json' => $engine->canonicalJson($scores),
            'percentage_raw' => $raw,
            'percentage_normalized' => $converted['percentage_normalized'],
            'seait_grade' => $converted['seait_grade'],
            'entry_state' => 'DRAFT',
            'mark_type' => 'NUMERIC',
        ]);
    }
}
