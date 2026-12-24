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
CREATE TABLE dbo.subjects (
    subject_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_subjects PRIMARY KEY,
    department_id BIGINT NOT NULL,
    subject_code NVARCHAR(40) NOT NULL,
    subject_title NVARCHAR(180) NOT NULL,
    units DECIMAL(5,2) NOT NULL,
    is_academic BIT NOT NULL CONSTRAINT DF_subjects_academic DEFAULT (1),
    includes_in_gwa BIT NOT NULL CONSTRAINT DF_subjects_gwa DEFAULT (1),
    is_active BIT NOT NULL CONSTRAINT DF_subjects_active DEFAULT (1),
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_subjects_created DEFAULT (SYSUTCDATETIME()),
    updated_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_subjects_updated DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT CK_subjects_units CHECK (units > 0),
    CONSTRAINT UQ_subjects_department_code UNIQUE (department_id, subject_code),
    CONSTRAINT FK_subjects_department FOREIGN KEY (department_id) REFERENCES dbo.academic_departments(department_id)
);
SQL
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[subjects];');
    }
};
