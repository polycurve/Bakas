<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sequence for race-free grade-slip ID allocation (P1-07), replacing
     * MAX(grade_slip_id)+1 prediction. Starts after any existing slip so
     * pre-existing rows never collide; sequences are not tables, so the
     * 18-table cap is unchanged.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
DECLARE @next_id BIGINT = (SELECT ISNULL(MAX(grade_slip_id), 0) + 1 FROM dbo.grade_slips);

IF NOT EXISTS (
    SELECT 1
    FROM sys.sequences
    WHERE schema_id = SCHEMA_ID('dbo')
      AND name = 'seq_grade_slip_id'
)
BEGIN
    DECLARE @create_sql NVARCHAR(MAX) =
        N'CREATE SEQUENCE dbo.seq_grade_slip_id AS BIGINT START WITH '
        + CAST(@next_id AS NVARCHAR(20))
        + N' INCREMENT BY 1 NO CACHE';
    EXEC sys.sp_executesql @create_sql;
END;
SQL
        );
    }

    public function down(): void
    {
        DB::statement('DROP SEQUENCE IF EXISTS dbo.seq_grade_slip_id;');
    }
};
