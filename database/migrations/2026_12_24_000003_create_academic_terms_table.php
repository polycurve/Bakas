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
CREATE TABLE dbo.academic_terms (
    term_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_academic_terms PRIMARY KEY,
    term_code NVARCHAR(30) NOT NULL,
    academic_year NVARCHAR(20) NOT NULL,
    semester_name NVARCHAR(30) NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    term_status VARCHAR(16) NOT NULL CONSTRAINT DF_terms_status DEFAULT ('DRAFT'),
    created_by BIGINT NOT NULL,
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_terms_created DEFAULT (SYSUTCDATETIME()),
    updated_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_terms_updated DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT UQ_terms_code UNIQUE (term_code),
    CONSTRAINT CK_terms_dates CHECK (ends_on >= starts_on),
    CONSTRAINT CK_terms_status CHECK (term_status IN ('DRAFT','ACTIVE','CLOSED')),
    CONSTRAINT FK_terms_created_by FOREIGN KEY (created_by) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement('CREATE INDEX IX_terms_status_starts ON dbo.academic_terms(term_status, starts_on);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[academic_terms];');
    }
};
