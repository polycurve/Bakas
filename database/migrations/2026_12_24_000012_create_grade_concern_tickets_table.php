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
CREATE TABLE dbo.grade_concern_tickets (
    ticket_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_grade_concern_tickets PRIMARY KEY,
    enrollment_id BIGINT NOT NULL,
    student_user_id BIGINT NOT NULL,
    assigned_to BIGINT NULL,
    category VARCHAR(30) NOT NULL,
    message NVARCHAR(3000) NOT NULL,
    ticket_status VARCHAR(16) NOT NULL CONSTRAINT DF_ticket_status DEFAULT ('OPEN'),
    staff_response NVARCHAR(3000) NULL,
    opened_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_ticket_opened DEFAULT (SYSUTCDATETIME()),
    resolved_at_utc DATETIME2(6) NULL,
    row_version ROWVERSION,
    CONSTRAINT CK_ticket_status CHECK (ticket_status IN ('OPEN','IN_REVIEW','RESOLVED','CLOSED')),
    CONSTRAINT FK_ticket_enrollment FOREIGN KEY (enrollment_id) REFERENCES dbo.enrollments(enrollment_id),
    CONSTRAINT FK_ticket_student FOREIGN KEY (student_user_id) REFERENCES dbo.users(user_id),
    CONSTRAINT FK_ticket_assignee FOREIGN KEY (assigned_to) REFERENCES dbo.users(user_id)
);
SQL
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[grade_concern_tickets];');
    }
};
