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
CREATE TABLE dbo.grade_change_approvals (
    approval_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_grade_change_approvals PRIMARY KEY,
    change_request_id BIGINT NOT NULL,
    step_no TINYINT NOT NULL,
    required_role_code VARCHAR(24) NOT NULL,
    decision VARCHAR(16) NOT NULL,
    decided_by BIGINT NOT NULL,
    approver_person_key UNIQUEIDENTIFIER NOT NULL,
    decision_reason NVARCHAR(2000) NOT NULL,
    decided_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_approval_decided DEFAULT (SYSUTCDATETIME()),
    totp_verified_at_utc DATETIME2(6) NULL,
    totp_action_hash BINARY(32) NULL,
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_approval_created DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT UQ_approval_request_step UNIQUE (change_request_id, step_no),
    CONSTRAINT UQ_approval_request_person UNIQUE (change_request_id, approver_person_key),
    CONSTRAINT CK_approval_role CHECK (required_role_code IN ('PROGRAM_HEAD','COLLEGE_DEAN','VPAA')),
    CONSTRAINT CK_approval_decision CHECK (decision IN ('RECOMMEND','APPROVE','REJECT')),
    CONSTRAINT FK_approval_request FOREIGN KEY (change_request_id) REFERENCES dbo.grade_change_requests(change_request_id),
    CONSTRAINT FK_approval_actor_person FOREIGN KEY (decided_by, approver_person_key) REFERENCES dbo.users(user_id, person_key)
);
SQL
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[grade_change_approvals];');
    }
};
