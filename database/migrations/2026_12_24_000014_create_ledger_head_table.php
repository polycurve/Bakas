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
CREATE TABLE dbo.ledger_head (
    head_id TINYINT NOT NULL CONSTRAINT PK_ledger_head PRIMARY KEY,
    last_sequence BIGINT NOT NULL,
    last_hash BINARY(32) NULL,
    updated_at_utc DATETIME2(6) NOT NULL,
    row_version ROWVERSION,
    CONSTRAINT CK_ledger_head_singleton CHECK (head_id = 1)
);
SQL
        );

        DB::statement('INSERT INTO dbo.ledger_head(head_id, last_sequence, last_hash, updated_at_utc) VALUES (1, 0, NULL, SYSUTCDATETIME());');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[ledger_head];');
    }
};
