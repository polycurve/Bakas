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
CREATE TABLE dbo.grade_slips (
    grade_slip_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_grade_slips PRIMARY KEY,
    student_user_id BIGINT NOT NULL,
    term_id BIGINT NOT NULL,
    version_no INT NOT NULL,
    snapshot_bytes VARBINARY(MAX) NOT NULL,
    snapshot_hash BINARY(32) NOT NULL,
    signature BINARY(32) NOT NULL,
    signing_key_version VARCHAR(30) NOT NULL,
    verification_token_hash BINARY(32) NOT NULL,
    slip_status VARCHAR(16) NOT NULL CONSTRAINT DF_slips_status DEFAULT ('VALID'),
    issued_by BIGINT NOT NULL,
    issued_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_slips_issued DEFAULT (SYSUTCDATETIME()),
    revoked_by BIGINT NULL,
    revoked_at_utc DATETIME2(6) NULL,
    revocation_reason NVARCHAR(1000) NULL,
    CONSTRAINT UQ_slips_student_term_version UNIQUE (student_user_id, term_id, version_no),
    CONSTRAINT UQ_slips_token_hash UNIQUE (verification_token_hash),
    CONSTRAINT CK_slips_status CHECK (slip_status IN ('VALID','SUPERSEDED','REVOKED')),
    CONSTRAINT FK_slips_student FOREIGN KEY (student_user_id) REFERENCES dbo.users(user_id),
    CONSTRAINT FK_slips_term FOREIGN KEY (term_id) REFERENCES dbo.academic_terms(term_id),
    CONSTRAINT FK_slips_issuer FOREIGN KEY (issued_by) REFERENCES dbo.users(user_id),
    CONSTRAINT FK_slips_revoker FOREIGN KEY (revoked_by) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement("CREATE UNIQUE INDEX UX_grade_slips_one_valid_per_student_term ON dbo.grade_slips(student_user_id, term_id) WHERE slip_status = 'VALID';");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[grade_slips];');
    }
};
