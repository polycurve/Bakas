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
CREATE TABLE dbo.enrollments (
    enrollment_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_enrollments PRIMARY KEY,
    section_id BIGINT NOT NULL,
    student_user_id BIGINT NOT NULL,
    enrollment_status VARCHAR(16) NOT NULL CONSTRAINT DF_enrollments_status DEFAULT ('ENROLLED'),
    enrolled_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_enrollments_enrolled DEFAULT (SYSUTCDATETIME()),
    status_changed_at_utc DATETIME2(6) NULL,
    created_by BIGINT NOT NULL,
    row_version ROWVERSION,
    CONSTRAINT UQ_enrollments_section_student UNIQUE (section_id, student_user_id),
    CONSTRAINT CK_enrollments_status CHECK (enrollment_status IN ('ENROLLED','DROPPED','WITHDRAWN','COMPLETED')),
    CONSTRAINT FK_enrollments_section FOREIGN KEY (section_id) REFERENCES dbo.class_sections(section_id),
    CONSTRAINT FK_enrollments_student FOREIGN KEY (student_user_id) REFERENCES dbo.users(user_id),
    CONSTRAINT FK_enrollments_created_by FOREIGN KEY (created_by) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement('CREATE INDEX IX_enrollments_student_status ON dbo.enrollments(student_user_id, enrollment_status);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[enrollments];');
    }
};
