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
CREATE TABLE dbo.academic_departments (
    department_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_academic_departments PRIMARY KEY,
    department_code NVARCHAR(30) NOT NULL,
    department_name NVARCHAR(160) NOT NULL,
    college_name NVARCHAR(160) NOT NULL,
    parent_department_id BIGINT NULL,
    is_active BIT NOT NULL CONSTRAINT DF_departments_active DEFAULT (1),
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_departments_created DEFAULT (SYSUTCDATETIME()),
    updated_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_departments_updated DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT UQ_departments_code UNIQUE (department_code),
    CONSTRAINT FK_departments_parent FOREIGN KEY (parent_department_id)
        REFERENCES dbo.academic_departments(department_id)
);
SQL
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[academic_departments];');
    }
};
