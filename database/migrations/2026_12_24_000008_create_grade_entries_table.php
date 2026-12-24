<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE dbo.grade_entries (
    grade_entry_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_grade_entries PRIMARY KEY,
    enrollment_id BIGINT NOT NULL,
    formula_version_id BIGINT NULL,
    component_scores_json NVARCHAR(MAX) NULL,
    percentage_raw DECIMAL(12,8) NULL,
    percentage_normalized DECIMAL(5,1) NULL,
    seait_grade DECIMAL(2,1) NULL,
    entry_state VARCHAR(18) NOT NULL CONSTRAINT DF_grade_entry_state DEFAULT ('DRAFT'),
    mark_type VARCHAR(12) NOT NULL CONSTRAINT DF_grade_mark_type DEFAULT ('NUMERIC'),
    submitted_by BIGINT NULL,
    submitted_at_utc DATETIME2(6) NULL,
    last_ledger_sequence BIGINT NULL,
    grade_content_hash BINARY(32) NULL,
    updated_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_grade_updated DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT UQ_grade_entries_enrollment UNIQUE (enrollment_id),
    CONSTRAINT CK_grade_component_json CHECK (component_scores_json IS NULL OR ISJSON(component_scores_json) = 1),
    CONSTRAINT CK_grade_entry_state CHECK (entry_state IN ('DRAFT','SUBMITTED','FINAL','VOIDED')),
    CONSTRAINT CK_grade_mark_type CHECK (mark_type IN ('NUMERIC','INC','DR')),
    CONSTRAINT CK_grade_mark_values CHECK ((mark_type = 'NUMERIC' AND ((entry_state IN ('DRAFT','VOIDED') AND ((percentage_raw IS NULL AND percentage_normalized IS NULL AND seait_grade IS NULL) OR (percentage_raw IS NOT NULL AND percentage_normalized IS NOT NULL AND seait_grade IS NOT NULL))) OR (entry_state IN ('SUBMITTED','FINAL') AND percentage_raw IS NOT NULL AND percentage_normalized IS NOT NULL AND seait_grade IS NOT NULL))) OR (mark_type IN ('INC','DR') AND percentage_raw IS NULL AND percentage_normalized IS NULL AND seait_grade IS NULL)),
    CONSTRAINT CK_grade_percentage CHECK (
        (percentage_raw IS NULL OR (percentage_raw >= 0 AND percentage_raw <= 100))
        AND (percentage_normalized IS NULL OR (percentage_normalized >= 0 AND percentage_normalized <= 100))
    ),
    CONSTRAINT CK_grade_seait CHECK (seait_grade IS NULL OR seait_grade IN (1.0,1.1,1.2,1.3,1.4,1.5,1.6,1.7,1.8,1.9,2.0,2.1,2.2,2.3,2.4,2.5,2.6,2.7,2.8,2.9,3.0,5.0)),
    CONSTRAINT FK_grade_enrollment FOREIGN KEY (enrollment_id) REFERENCES dbo.enrollments(enrollment_id),
    CONSTRAINT FK_grade_formula FOREIGN KEY (formula_version_id) REFERENCES dbo.grade_formula_versions(formula_version_id),
    CONSTRAINT FK_grade_submitted_by FOREIGN KEY (submitted_by) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement('CREATE INDEX IX_grade_entries_state_updated ON dbo.grade_entries(entry_state, updated_at_utc);');
        DB::statement('CREATE INDEX IX_grade_entries_mark_type ON dbo.grade_entries(mark_type);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[grade_entries];');
    }
};
