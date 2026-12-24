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
CREATE TABLE dbo.class_sections (
    section_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_class_sections PRIMARY KEY,
    term_id BIGINT NOT NULL,
    subject_id BIGINT NOT NULL,
    department_id BIGINT NOT NULL,
    section_code NVARCHAR(40) NOT NULL,
    instructor_user_id BIGINT NOT NULL,
    program_head_user_id BIGINT NULL,
    college_dean_user_id BIGINT NULL,
    grade_submission_deadline_utc DATETIME2(6) NOT NULL,
    late_change_cutoff_utc DATETIME2(6) NOT NULL,
    section_status VARCHAR(16) NOT NULL CONSTRAINT DF_sections_status DEFAULT ('DRAFT'),
    created_by BIGINT NOT NULL,
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_sections_created DEFAULT (SYSUTCDATETIME()),
    updated_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_sections_updated DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT CK_sections_cutoff CHECK (late_change_cutoff_utc >= grade_submission_deadline_utc),
    CONSTRAINT CK_sections_status CHECK (section_status IN ('DRAFT','OPEN','LOCKED','CLOSED')),
    CONSTRAINT UQ_sections_term_code UNIQUE (term_id, section_code),
    CONSTRAINT FK_sections_term FOREIGN KEY (term_id) REFERENCES dbo.academic_terms(term_id),
    CONSTRAINT FK_sections_subject FOREIGN KEY (subject_id) REFERENCES dbo.subjects(subject_id),
    CONSTRAINT FK_sections_department FOREIGN KEY (department_id) REFERENCES dbo.academic_departments(department_id),
    CONSTRAINT FK_sections_instructor FOREIGN KEY (instructor_user_id) REFERENCES dbo.users(user_id),
    CONSTRAINT FK_sections_program_head FOREIGN KEY (program_head_user_id) REFERENCES dbo.users(user_id),
    CONSTRAINT FK_sections_college_dean FOREIGN KEY (college_dean_user_id) REFERENCES dbo.users(user_id),
    CONSTRAINT FK_sections_created_by FOREIGN KEY (created_by) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement('CREATE INDEX IX_sections_instructor_term ON dbo.class_sections(instructor_user_id, term_id);');
        DB::statement('CREATE INDEX IX_sections_department_term ON dbo.class_sections(department_id, term_id);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[class_sections];');
    }
};
