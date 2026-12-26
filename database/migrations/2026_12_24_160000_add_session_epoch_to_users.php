<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Forward migration for existing databases created before users.session_epoch
     * existed. Fresh databases already receive the column from
     * create_users_table, so this is a guarded no-op there.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
IF COL_LENGTH('dbo.users', 'session_epoch') IS NULL
BEGIN
    ALTER TABLE dbo.users ADD session_epoch INT NOT NULL CONSTRAINT DF_users_session_epoch DEFAULT (0);
END;
SQL
        );
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
IF COL_LENGTH('dbo.users', 'session_epoch') IS NOT NULL
BEGIN
    ALTER TABLE dbo.users DROP CONSTRAINT IF EXISTS DF_users_session_epoch;
    ALTER TABLE dbo.users DROP COLUMN session_epoch;
END;
SQL
        );
    }
};
