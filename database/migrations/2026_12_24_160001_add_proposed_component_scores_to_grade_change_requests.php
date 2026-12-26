<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Forward migration for existing databases created before
     * grade_change_requests.proposed_component_scores_json existed (P0-09).
     * Fresh databases already receive the column from
     * create_grade_change_requests_table, so this is a guarded no-op there.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
IF COL_LENGTH('dbo.grade_change_requests', 'proposed_component_scores_json') IS NULL
BEGIN
    ALTER TABLE dbo.grade_change_requests ADD proposed_component_scores_json NVARCHAR(MAX) NULL;
END;
SQL
        );

        DB::statement(<<<'SQL'
IF NOT EXISTS (
    SELECT 1
    FROM sys.check_constraints
    WHERE parent_object_id = OBJECT_ID('dbo.grade_change_requests')
      AND name = 'CK_change_proposed_components_json'
)
BEGIN
    ALTER TABLE dbo.grade_change_requests
        ADD CONSTRAINT CK_change_proposed_components_json
        CHECK (proposed_component_scores_json IS NULL OR ISJSON(proposed_component_scores_json) = 1);
END;
SQL
        );
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
IF EXISTS (
    SELECT 1
    FROM sys.check_constraints
    WHERE parent_object_id = OBJECT_ID('dbo.grade_change_requests')
      AND name = 'CK_change_proposed_components_json'
)
BEGIN
    ALTER TABLE dbo.grade_change_requests DROP CONSTRAINT CK_change_proposed_components_json;
END;
SQL
        );

        DB::statement(<<<'SQL'
IF COL_LENGTH('dbo.grade_change_requests', 'proposed_component_scores_json') IS NOT NULL
BEGIN
    ALTER TABLE dbo.grade_change_requests DROP COLUMN proposed_component_scores_json;
END;
SQL
        );
    }
};
