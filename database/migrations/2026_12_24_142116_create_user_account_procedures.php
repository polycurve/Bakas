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
CREATE OR ALTER PROCEDURE dbo.usp_ProvisionUser
    @actor_user_id BIGINT,
    @email NVARCHAR(254),
    @display_name NVARCHAR(160),
    @role_code VARCHAR(24),
    @password_hash NVARCHAR(255),
    @department_id BIGINT = NULL,
    @student_number NVARCHAR(40) = NULL,
    @reason NVARCHAR(500) = NULL,
    @user_id BIGINT = NULL OUTPUT,
    @new_person_key UNIQUEIDENTIFIER = NULL OUTPUT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_ProvisionUser requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @audit_id BIGINT;
    DECLARE @person_key UNIQUEIDENTIFIER = NEWID();

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL
    BEGIN
        ;THROW 51201, 'Actor is not an active authorized user.', 1;
    END;

    IF @actor_role <> 'ADMINISTRATOR'
    BEGIN
        ;THROW 51201, 'Actor is not an active authorized user.', 1;
    END;

    IF @email IS NULL OR LEN(LTRIM(RTRIM(@email))) = 0
        OR @display_name IS NULL OR LEN(LTRIM(RTRIM(@display_name))) = 0
        OR @password_hash IS NULL OR LEN(LTRIM(RTRIM(@password_hash))) = 0
        OR @role_code IS NULL OR LEN(LTRIM(RTRIM(@role_code))) = 0
    BEGIN
        ;THROW 51202, 'Provisioning requires email, display name, password hash and role code.', 1;
    END;

    IF @role_code NOT IN ('INSTRUCTOR','PROGRAM_HEAD','COLLEGE_DEAN','VPAA','REGISTRAR','STUDENT','ADMINISTRATOR','AUDITOR')
    BEGIN
        ;THROW 51202, 'Role code is not allowlisted.', 1;
    END;

    IF @role_code = 'ADMINISTRATOR'
    BEGIN
        ;THROW 51216, 'Administrator accounts are bootstrap-only and cannot be provisioned via the application.', 1;
    END;

    IF EXISTS (SELECT 1 FROM dbo.users WHERE email = @email)
    BEGIN
        ;THROW 51203, 'An account with this email already exists.', 1;
    END;

    INSERT INTO dbo.users (
        department_id,
        person_key,
        student_number,
        email,
        display_name,
        role_code,
        password,
        is_active,
        must_change_password
    )
    VALUES (
        @department_id,
        @person_key,
        @student_number,
        @email,
        @display_name,
        @role_code,
        @password_hash,
        1,
        1
    );

    SET @user_id = SCOPE_IDENTITY();
    SET @new_person_key = @person_key;

    DECLARE @audit_target_id NVARCHAR(100) = CAST(@user_id AS NVARCHAR(100));
    DECLARE @audit_details_json NVARCHAR(MAX) = CONCAT(N'{"role_code":"', @role_code, N'"}');
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACCOUNT',
        @event_name = 'USER_PROVISIONED',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = @audit_details_json,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_UpdateUserAccount
    @actor_user_id BIGINT,
    @user_id BIGINT,
    @email NVARCHAR(254),
    @display_name NVARCHAR(160),
    @role_code VARCHAR(24),
    @is_active BIT,
    @department_id BIGINT = NULL,
    @student_number NVARCHAR(40) = NULL,
    @reason NVARCHAR(500) = NULL
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_UpdateUserAccount requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @current_role VARCHAR(24);
    DECLARE @current_is_active BIT;
    DECLARE @audit_id BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL
    BEGIN
        ;THROW 51201, 'Actor is not an active authorized user.', 1;
    END;

    IF @actor_role <> 'ADMINISTRATOR'
    BEGIN
        ;THROW 51201, 'Actor is not an active authorized user.', 1;
    END;

    SELECT @current_role = role_code,
           @current_is_active = is_active
    FROM dbo.users
    WHERE user_id = @user_id;

    IF @current_role IS NULL
    BEGIN
        ;THROW 51204, 'Target account not found.', 1;
    END;

    IF @role_code IS NULL OR LEN(LTRIM(RTRIM(@role_code))) = 0
        OR @role_code NOT IN ('INSTRUCTOR','PROGRAM_HEAD','COLLEGE_DEAN','VPAA','REGISTRAR','STUDENT','ADMINISTRATOR','AUDITOR')
    BEGIN
        ;THROW 51202, 'Role code is not allowlisted.', 1;
    END;

    IF @email IS NULL OR LEN(LTRIM(RTRIM(@email))) = 0
        OR @display_name IS NULL OR LEN(LTRIM(RTRIM(@display_name))) = 0
    BEGIN
        ;THROW 51202, 'Updating an account requires email and display name.', 1;
    END;

    IF @role_code = 'ADMINISTRATOR' AND @current_role <> 'ADMINISTRATOR'
    BEGIN
        ;THROW 51216, 'Administrator accounts are bootstrap-only and cannot be assigned via the application.', 1;
    END;

    IF @user_id = @actor_user_id AND (@role_code <> @current_role OR @is_active <> @current_is_active)
    BEGIN
        ;THROW 51205, 'Administrators cannot change their own role or active status.', 1;
    END;

    IF @current_role = 'ADMINISTRATOR' AND @current_is_active = 1
        AND (@role_code <> 'ADMINISTRATOR' OR @is_active = 0)
        AND NOT EXISTS (
            SELECT 1
            FROM dbo.users
            WHERE user_id <> @user_id AND role_code = 'ADMINISTRATOR' AND is_active = 1
        )
    BEGIN
        ;THROW 51206, 'Cannot deactivate or demote the last active administrator.', 1;
    END;

    IF EXISTS (SELECT 1 FROM dbo.users WHERE email = @email AND user_id <> @user_id)
    BEGIN
        ;THROW 51203, 'An account with this email already exists.', 1;
    END;

    UPDATE dbo.users
    SET department_id = @department_id,
        student_number = @student_number,
        email = @email,
        display_name = @display_name,
        role_code = @role_code,
        is_active = @is_active,
        session_epoch = CASE WHEN @is_active = 0 AND @current_is_active = 1 THEN session_epoch + 1 ELSE session_epoch END,
        updated_at_utc = SYSUTCDATETIME()
    WHERE user_id = @user_id;

    DECLARE @audit_target_id NVARCHAR(100) = CAST(@user_id AS NVARCHAR(100));
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'ACCOUNT',
        @event_name = 'USER_UPDATED',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = NULL,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_SetUserTwoFactorSecret
    @actor_user_id BIGINT,
    @user_id BIGINT,
    @two_factor_secret NVARCHAR(MAX)
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_SetUserTwoFactorSecret requires a caller-owned transaction.', 1;
    END;

    DECLARE @audit_id BIGINT;

    IF @actor_user_id <> @user_id
    BEGIN
        ;THROW 51207, 'TOTP enrollment secret can only be set by the account owner.', 1;
    END;

    IF @two_factor_secret IS NULL OR LEN(LTRIM(RTRIM(@two_factor_secret))) = 0
    BEGIN
        ;THROW 51208, 'TOTP enrollment secret is required.', 1;
    END;

    IF NOT EXISTS (SELECT 1 FROM dbo.users WHERE user_id = @user_id AND is_active = 1)
    BEGIN
        ;THROW 51208, 'TOTP is already confirmed or the account does not exist.', 1;
    END;

    UPDATE dbo.users
    SET two_factor_secret = @two_factor_secret,
        updated_at_utc = SYSUTCDATETIME()
    WHERE user_id = @user_id AND two_factor_confirmed_at IS NULL;

    IF @@ROWCOUNT = 0
    BEGIN
        ;THROW 51208, 'TOTP is already confirmed or the account does not exist.', 1;
    END;

    DECLARE @audit_target_id NVARCHAR(100) = CAST(@user_id AS NVARCHAR(100));
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'SECURITY',
        @event_name = 'TOTP_SECRET_SET',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = NULL,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_ConfirmUserTwoFactor
    @actor_user_id BIGINT,
    @user_id BIGINT,
    @two_factor_recovery_codes NVARCHAR(MAX),
    @expected_row_version BINARY(8)
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_ConfirmUserTwoFactor requires a caller-owned transaction.', 1;
    END;

    DECLARE @audit_id BIGINT;

    IF @actor_user_id <> @user_id
    BEGIN
        ;THROW 51207, 'TOTP enrollment secret can only be set by the account owner.', 1;
    END;

    IF @two_factor_recovery_codes IS NULL OR LEN(LTRIM(RTRIM(@two_factor_recovery_codes))) = 0
    BEGIN
        ;THROW 51209, 'TOTP confirmation requires recovery codes.', 1;
    END;

    UPDATE dbo.users
    SET two_factor_confirmed_at = SYSUTCDATETIME(),
        two_factor_recovery_codes = @two_factor_recovery_codes,
        updated_at_utc = SYSUTCDATETIME()
    WHERE user_id = @user_id
        AND two_factor_secret IS NOT NULL
        AND two_factor_confirmed_at IS NULL
        AND row_version = @expected_row_version;

    IF @@ROWCOUNT = 0
    BEGIN
        ;THROW 51209, 'TOTP confirmation conflicted (precondition or rowversion mismatch).', 1;
    END;

    DECLARE @audit_target_id NVARCHAR(100) = CAST(@user_id AS NVARCHAR(100));
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'SECURITY',
        @event_name = 'TOTP_CONFIRMED',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = NULL,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_ConsumeTotpStep
    @user_id BIGINT,
    @totp_step BIGINT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_ConsumeTotpStep requires a caller-owned transaction.', 1;
    END;

    IF @totp_step IS NULL OR @totp_step < 0
    BEGIN
        ;THROW 51210, 'TOTP step already consumed or stale.', 1;
    END;

    UPDATE dbo.users
    SET last_totp_step = @totp_step
    WHERE user_id = @user_id
        AND (last_totp_step IS NULL OR last_totp_step < @totp_step);

    IF @@ROWCOUNT = 0
    BEGIN
        ;THROW 51210, 'TOTP step already consumed or stale.', 1;
    END;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_DisableUserTwoFactor
    @actor_user_id BIGINT,
    @user_id BIGINT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_DisableUserTwoFactor requires a caller-owned transaction.', 1;
    END;

    DECLARE @target_role VARCHAR(24);
    DECLARE @audit_id BIGINT;

    IF @actor_user_id <> @user_id
    BEGIN
        ;THROW 51207, 'TOTP enrollment secret can only be set by the account owner.', 1;
    END;

    SELECT @target_role = role_code
    FROM dbo.users
    WHERE user_id = @user_id AND is_active = 1;

    IF @target_role IS NULL OR @target_role <> 'STUDENT'
    BEGIN
        ;THROW 51211, 'Only students may disable optional TOTP.', 1;
    END;

    UPDATE dbo.users
    SET two_factor_secret = NULL,
        two_factor_recovery_codes = NULL,
        two_factor_confirmed_at = NULL,
        last_totp_step = NULL,
        session_epoch = session_epoch + 1,
        updated_at_utc = SYSUTCDATETIME()
    WHERE user_id = @user_id;

    DECLARE @audit_target_id NVARCHAR(100) = CAST(@user_id AS NVARCHAR(100));
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'SECURITY',
        @event_name = 'TOTP_DISABLED',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = NULL,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_ResetUserMfa
    @actor_user_id BIGINT,
    @target_user_id BIGINT,
    @reason NVARCHAR(500)
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_ResetUserMfa requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @audit_id BIGINT;

    SELECT @actor_role = role_code
    FROM dbo.users
    WHERE user_id = @actor_user_id AND is_active = 1;

    IF @actor_role IS NULL
    BEGIN
        ;THROW 51201, 'Actor is not an active authorized user.', 1;
    END;

    IF @actor_role <> 'ADMINISTRATOR'
    BEGIN
        ;THROW 51201, 'Actor is not an active authorized user.', 1;
    END;

    IF @actor_user_id = @target_user_id
    BEGIN
        ;THROW 51212, 'Administrators must use their own settings to change their own MFA.', 1;
    END;

    IF NOT EXISTS (SELECT 1 FROM dbo.users WHERE user_id = @target_user_id)
    BEGIN
        ;THROW 51204, 'Target account not found.', 1;
    END;

    IF @reason IS NULL OR LEN(LTRIM(RTRIM(@reason))) = 0
    BEGIN
        ;THROW 51213, 'A reason is required for a privileged MFA reset.', 1;
    END;

    UPDATE dbo.users
    SET two_factor_secret = NULL,
        two_factor_recovery_codes = NULL,
        two_factor_confirmed_at = NULL,
        last_totp_step = NULL,
        session_epoch = session_epoch + 1,
        updated_at_utc = SYSUTCDATETIME()
    WHERE user_id = @target_user_id;

    DELETE FROM dbo.passkeys WHERE user_id = @target_user_id;

    -- File-backed sessions cannot be revoked from SQL Server; the application layer
    -- must invalidate the target user's sessions and any trusted-device state.
    DECLARE @audit_target_id NVARCHAR(100) = CAST(@target_user_id AS NVARCHAR(100));
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'SECURITY',
        @event_name = 'MFA_RESET',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = NULL,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_ReplaceRecoveryCodes
    @actor_user_id BIGINT,
    @user_id BIGINT,
    @two_factor_recovery_codes NVARCHAR(MAX),
    @expected_row_version BINARY(8)
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_ReplaceRecoveryCodes requires a caller-owned transaction.', 1;
    END;

    DECLARE @audit_id BIGINT;

    IF @actor_user_id <> @user_id
    BEGIN
        ;THROW 51207, 'TOTP enrollment secret can only be set by the account owner.', 1;
    END;

    IF @two_factor_recovery_codes IS NULL OR LEN(LTRIM(RTRIM(@two_factor_recovery_codes))) = 0
    BEGIN
        ;THROW 51214, 'Recovery-code rotation requires new recovery codes.', 1;
    END;

    UPDATE dbo.users
    SET two_factor_recovery_codes = @two_factor_recovery_codes,
        updated_at_utc = SYSUTCDATETIME()
    WHERE user_id = @user_id
        AND two_factor_confirmed_at IS NOT NULL
        AND row_version = @expected_row_version;

    IF @@ROWCOUNT = 0
    BEGIN
        ;THROW 51214, 'Recovery-code rotation conflicted (precondition or rowversion mismatch).', 1;
    END;

    DECLARE @audit_target_id NVARCHAR(100) = CAST(@user_id AS NVARCHAR(100));
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @actor_user_id,
        @event_category = 'SECURITY',
        @event_name = 'RECOVERY_CODES_ROTATED',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = NULL,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_UpdatePasswordHash
    @user_id BIGINT,
    @password_hash NVARCHAR(255),
    @actor_user_id BIGINT = NULL,
    @clear_must_change_password BIT = 0
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_UpdatePasswordHash requires a caller-owned transaction.', 1;
    END;

    DECLARE @actor_role VARCHAR(24);
    DECLARE @audit_actor BIGINT;
    DECLARE @audit_id BIGINT;

    IF @password_hash IS NULL OR LEN(LTRIM(RTRIM(@password_hash))) = 0
    BEGIN
        ;THROW 51215, 'Password hash is required.', 1;
    END;

    IF @actor_user_id IS NOT NULL AND @actor_user_id <> @user_id
    BEGIN
        SELECT @actor_role = role_code
        FROM dbo.users
        WHERE user_id = @actor_user_id AND is_active = 1;

        IF @actor_role IS NULL OR @actor_role <> 'ADMINISTRATOR'
        BEGIN
            ;THROW 51215, 'Actor may not change another account password.', 1;
        END;
    END;

    UPDATE dbo.users
    SET password = @password_hash,
        must_change_password = CASE WHEN @clear_must_change_password = 1 THEN CAST(0 AS BIT) ELSE must_change_password END,
        session_epoch = session_epoch + 1,
        updated_at_utc = SYSUTCDATETIME()
    WHERE user_id = @user_id;

    IF @@ROWCOUNT = 0
    BEGIN
        ;THROW 51204, 'Target account not found.', 1;
    END;

    SET @audit_actor = COALESCE(@actor_user_id, @user_id);

    DECLARE @audit_target_id NVARCHAR(100) = CAST(@user_id AS NVARCHAR(100));
    EXEC dbo.usp_AppendAuditLog
        @actor_user_id = @audit_actor,
        @event_category = 'AUTH',
        @event_name = 'PASSWORD_UPDATED',
        @target_type = 'users',
        @target_id = @audit_target_id,
        @result = 'SUCCESS',
        @details_json = NULL,
        @audit_log_id = @audit_id OUTPUT;
END
SQL);

        DB::statement(<<<'SQL'
CREATE OR ALTER PROCEDURE dbo.usp_UpdateLastLogin
    @user_id BIGINT
WITH EXECUTE AS OWNER
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    IF @@TRANCOUNT = 0
    BEGIN
        ;THROW 51340, 'usp_UpdateLastLogin requires a caller-owned transaction.', 1;
    END;

    UPDATE dbo.users
    SET last_login_at_utc = SYSUTCDATETIME()
    WHERE user_id = @user_id;
END
SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_UpdateLastLogin;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_UpdatePasswordHash;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_ReplaceRecoveryCodes;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_ResetUserMfa;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_DisableUserTwoFactor;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_ConsumeTotpStep;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_ConfirmUserTwoFactor;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_SetUserTwoFactorSecret;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_UpdateUserAccount;');
        DB::statement('DROP PROCEDURE IF EXISTS dbo.usp_ProvisionUser;');
    }
};
