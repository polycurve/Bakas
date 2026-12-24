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
CREATE TABLE dbo.grade_formula_versions (
    formula_version_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_grade_formula_versions PRIMARY KEY,
    section_id BIGINT NOT NULL,
    version_no INT NOT NULL,
    formula_name NVARCHAR(120) NOT NULL,
    definition_json NVARCHAR(MAX) NOT NULL,
    definition_hash BINARY(32) NOT NULL,
    created_by BIGINT NOT NULL,
    effective_at_utc DATETIME2(6) NOT NULL,
    locked_at_utc DATETIME2(6) NULL,
    is_active BIT NOT NULL CONSTRAINT DF_formula_active DEFAULT (1),
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_formula_created DEFAULT (SYSUTCDATETIME()),
    updated_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_formula_updated DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT CK_formula_json CHECK (ISJSON(definition_json) = 1),
    CONSTRAINT UQ_formula_section_version UNIQUE (section_id, version_no),
    CONSTRAINT FK_formula_section FOREIGN KEY (section_id) REFERENCES dbo.class_sections(section_id),
    CONSTRAINT FK_formula_created_by FOREIGN KEY (created_by) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement('CREATE INDEX IX_formula_section_active ON dbo.grade_formula_versions(section_id, is_active);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[grade_formula_versions];');
    }
};
