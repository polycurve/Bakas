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
CREATE TABLE dbo.password_reset_tokens (
    email NVARCHAR(254) NOT NULL PRIMARY KEY,
    token NVARCHAR(MAX) NOT NULL,
    created_at DATETIME2 NULL
);
SQL
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS dbo.[password_reset_tokens];');
    }
};
