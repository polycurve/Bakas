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
CREATE TABLE dbo.grade_ledger (
    ledger_id BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_grade_ledger PRIMARY KEY,
    sequence_no BIGINT NOT NULL,
    event_id UNIQUEIDENTIFIER NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    aggregate_type VARCHAR(30) NOT NULL,
    aggregate_id BIGINT NOT NULL,
    actor_user_id BIGINT NOT NULL,
    recorded_at_utc DATETIME2(6) NOT NULL,
    previous_hash BINARY(32) NULL,
    canonical_event_bytes VARBINARY(MAX) NOT NULL,
    entry_hash BINARY(32) NOT NULL,
    key_version VARCHAR(30) NOT NULL,
    CONSTRAINT UQ_grade_ledger_sequence UNIQUE (sequence_no),
    CONSTRAINT UQ_grade_ledger_event UNIQUE (event_id),
    CONSTRAINT FK_ledger_actor FOREIGN KEY (actor_user_id) REFERENCES dbo.users(user_id)
);
SQL
        );

        DB::statement('CREATE INDEX IX_grade_ledger_aggregate ON dbo.grade_ledger(aggregate_type, aggregate_id, sequence_no);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[grade_ledger];');
    }
};
