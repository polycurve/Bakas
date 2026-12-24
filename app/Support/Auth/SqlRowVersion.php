<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\DB;

class SqlRowVersion
{
    /**
     * Read the users.row_version concurrency token as a hex literal string.
     *
     * PDO sqlsrv cannot bind binary rowversion values directly as string
     * parameters; procedures expect callers to pass
     * CONVERT(BINARY(8), ?, 1) using this hex representation.
     */
    public static function hexForUser(int $userId): string
    {
        $binary = (string) DB::selectOne(
            'SELECT row_version FROM dbo.users WHERE user_id = ?',
            [$userId]
        )->row_version;

        return '0x'.bin2hex($binary);
    }
}
