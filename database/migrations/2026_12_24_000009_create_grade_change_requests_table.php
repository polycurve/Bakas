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
CREATE TABLE dbo.grade_change_requests (
    change_request_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_grade_change_requests PRIMARY KEY,
    grade_entry_id BIGINT NOT NULL,
    requested_by BIGINT NOT NULL,
    requester_person_key UNIQUEIDENTIFIER NOT NULL,
    route_type VARCHAR(20) NOT NULL,
    old_mark_type VARCHAR(12) NOT NULL,
    old_percentage_raw DECIMAL(12,8) NULL,
    old_percentage_normalized DECIMAL(5,1) NULL,
    old_grade DECIMAL(2,1) NULL,
    proposed_mark_type VARCHAR(12) NOT NULL,
    proposed_percentage_raw DECIMAL(12,8) NULL,
    proposed_percentage_normalized DECIMAL(5,1) NULL,
    proposed_grade DECIMAL(2,1) NULL,
    proposed_component_scores_json NVARCHAR(MAX) NULL,
    old_row_version BINARY(8) NOT NULL,
    reason_code VARCHAR(30) NOT NULL,
    reason_text NVARCHAR(2000) NOT NULL,
    evidence_reference NVARCHAR(500) NULL,
    request_status VARCHAR(20) NOT NULL CONSTRAINT DF_change_status DEFAULT ('PENDING'),
    requested_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_change_requested DEFAULT (SYSUTCDATETIME()),
    applied_at_utc DATETIME2(6) NULL,
    applied_by BIGINT NULL,
    created_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_change_created DEFAULT (SYSUTCDATETIME()),
    row_version ROWVERSION,
    CONSTRAINT CK_change_route CHECK (route_type IN ('PRE_DEADLINE','POST_DEADLINE')),
    CONSTRAINT CK_change_old_mark_type CHECK (old_mark_type IN ('NUMERIC','INC','DR')),
    CONSTRAINT CK_change_proposed_mark_type CHECK (proposed_mark_type IN ('NUMERIC','INC','DR')),
    CONSTRAINT CK_change_old_mark_values CHECK ((old_mark_type = 'NUMERIC' AND old_percentage_raw IS NOT NULL AND old_percentage_raw BETWEEN 0 AND 100 AND old_percentage_normalized IS NOT NULL AND old_percentage_normalized BETWEEN 0 AND 100 AND old_grade IS NOT NULL AND old_grade IN (1.0,1.1,1.2,1.3,1.4,1.5,1.6,1.7,1.8,1.9,2.0,2.1,2.2,2.3,2.4,2.5,2.6,2.7,2.8,2.9,3.0,5.0)) OR (old_mark_type IN ('INC','DR') AND old_percentage_raw IS NULL AND old_percentage_normalized IS NULL AND old_grade IS NULL)),
    CONSTRAINT CK_change_proposed_mark_values CHECK ((proposed_mark_type = 'NUMERIC' AND proposed_percentage_raw IS NOT NULL AND proposed_percentage_raw BETWEEN 0 AND 100 AND proposed_percentage_normalized IS NOT NULL AND proposed_percentage_normalized BETWEEN 0 AND 100 AND proposed_grade IS NOT NULL AND proposed_grade IN (1.0,1.1,1.2,1.3,1.4,1.5,1.6,1.7,1.8,1.9,2.0,2.1,2.2,2.3,2.4,2.5,2.6,2.7,2.8,2.9,3.0,5.0)) OR (proposed_mark_type IN ('INC','DR') AND proposed_percentage_raw IS NULL AND proposed_percentage_normalized IS NULL AND proposed_grade IS NULL)),
    CONSTRAINT CK_change_proposed_components_json CHECK (proposed_component_scores_json IS NULL OR ISJSON(proposed_component_scores_json) = 1),
    CONSTRAINT CK_change_status CHECK (request_status IN ('PENDING','RECOMMENDED','APPROVED','REJECTED','APPLIED','EXPIRED','CANCELLED')),
    CONSTRAINT FK_change_grade FOREIGN KEY (grade_entry_id) REFERENCES dbo.grade_entries(grade_entry_id),
    CONSTRAINT FK_change_requester_person FOREIGN KEY (requested_by, requester_person_key) REFERENCES dbo.users(user_id, person_key),
    CONSTRAINT FK_change_applied_by FOREIGN KEY (applied_by) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement("CREATE UNIQUE INDEX UX_grade_change_one_open_per_grade ON dbo.grade_change_requests(grade_entry_id) WHERE request_status IN ('PENDING','RECOMMENDED','APPROVED');");
        DB::statement('CREATE INDEX IX_change_status_requested ON dbo.grade_change_requests(request_status, requested_at_utc);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[grade_change_requests];');
    }
};
