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
CREATE TABLE dbo.users (
    user_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_users PRIMARY KEY,
    department_id BIGINT NULL,
    person_key UNIQUEIDENTIFIER NOT NULL,
    student_number NVARCHAR(40) NULL,
    email NVARCHAR(254) NOT NULL,
    display_name NVARCHAR(160) NOT NULL,
    role_code VARCHAR(24) NOT NULL,
    password NVARCHAR(255) NOT NULL,
    two_factor_secret NVARCHAR(MAX) NULL,
    two_factor_recovery_codes NVARCHAR(MAX) NULL,
    two_factor_confirmed_at DATETIME2(6) NULL,
    last_totp_step BIGINT NULL,
    is_active BIT NOT NULL CONSTRAINT DF_users_active DEFAULT (1),
    must_change_password BIT NOT NULL CONSTRAINT DF_users_change_password DEFAULT (0),
    session_epoch INT NOT NULL CONSTRAINT DF_users_session_epoch DEFAULT (0),
    last_login_at_utc DATETIME2(6) NULL,
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_users_created DEFAULT (SYSUTCDATETIME()),
    updated_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_users_updated DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT UQ_users_email UNIQUE (email),
    CONSTRAINT UQ_users_user_person UNIQUE (user_id, person_key),
    CONSTRAINT CK_users_role CHECK (role_code IN ('INSTRUCTOR','PROGRAM_HEAD','COLLEGE_DEAN','VPAA','REGISTRAR','STUDENT','ADMINISTRATOR','AUDITOR')),
    CONSTRAINT FK_users_department FOREIGN KEY (department_id) REFERENCES dbo.academic_departments(department_id)
);
SQL
        );

        DB::statement('CREATE UNIQUE INDEX UX_users_student_number_present ON dbo.users(student_number) WHERE student_number IS NOT NULL;');
        DB::statement('CREATE INDEX IX_users_person_key ON dbo.users(person_key);');
        DB::statement('CREATE INDEX IX_users_role_dept_active ON dbo.users(role_code, department_id, is_active);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[users];');
    }
};
