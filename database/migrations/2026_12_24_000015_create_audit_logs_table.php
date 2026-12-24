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
CREATE TABLE dbo.audit_logs (
    audit_log_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_audit_logs PRIMARY KEY,
    actor_user_id BIGINT NULL,
    event_category VARCHAR(30) NOT NULL,
    event_name VARCHAR(80) NOT NULL,
    target_type VARCHAR(40) NULL,
    target_id NVARCHAR(100) NULL,
    result VARCHAR(16) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent NVARCHAR(512) NULL,
    correlation_id UNIQUEIDENTIFIER NOT NULL,
    details_json NVARCHAR(MAX) NULL,
    occurred_at_utc DATETIME2(6) NOT NULL CONSTRAINT DF_audit_occurred DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT CK_audit_details_json CHECK (details_json IS NULL OR ISJSON(details_json) = 1),
    CONSTRAINT FK_audit_actor FOREIGN KEY (actor_user_id) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement('CREATE INDEX IX_audit_occurred ON dbo.audit_logs(occurred_at_utc DESC);');
        DB::statement('CREATE INDEX IX_audit_actor_event ON dbo.audit_logs(actor_user_id, event_name, occurred_at_utc DESC);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[audit_logs];');
    }
};
