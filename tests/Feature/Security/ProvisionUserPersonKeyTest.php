<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P0-13: usp_ProvisionUser must never accept a caller-supplied person_key.
 * person_key is server-generated (single-account default until an approved
 * identity-linking procedure exists).
 */
class ProvisionUserPersonKeyTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
    private function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

    private function makeAdmin(): User
    {
        return User::factory()->create(['role_code' => 'ADMINISTRATOR', 'two_factor_confirmed_at' => now()]);
    }

    public function test_direct_procedure_call_cannot_supply_a_person_key(): void
    {
        $admin = $this->makeAdmin();
        $suppliedKey = (string) Str::uuid();
        $email = 'synthetic.p0-13-supplied@bakas.test';

        $threw = false;
        try {
            DB::select(
                'DECLARE @uid BIGINT;
                 EXEC dbo.usp_ProvisionUser
                    @actor_user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @password_hash = ?,
                    @person_key = ?, @user_id = @uid OUTPUT;',
                [$admin->user_id, $email, 'Synthetic Supplied Key', 'INSTRUCTOR', Hash::make('Temp-Password-123!'), $suppliedKey]
            );
        } catch (QueryException $e) {
            $threw = true;
            $this->assertStringContainsString('person_key', $e->getMessage());
        }

        $this->assertTrue($threw, 'Direct EXEC with @person_key must be rejected.');
        $this->assertSame(0, DB::table('users')->where('email', $email)->count());
    }

    public function test_provisioning_always_generates_a_server_side_person_key(): void
    {
        $admin = $this->makeAdmin();

        $keys = [];
        foreach (['a', 'b'] as $suffix) {
            $email = 'synthetic.p0-13-generated-'.$suffix.'@bakas.test';
            $rows = DB::transaction(fn () => DB::select(
                'DECLARE @uid BIGINT, @pk UNIQUEIDENTIFIER;
                 EXEC dbo.usp_ProvisionUser
                    @actor_user_id = ?, @email = ?, @display_name = ?, @role_code = ?, @password_hash = ?,
                    @user_id = @uid OUTPUT, @new_person_key = @pk OUTPUT;
                 SELECT @uid AS user_id, @pk AS person_key;',
                [$admin->user_id, $email, 'Synthetic Generated '.$suffix, 'INSTRUCTOR', Hash::make('Temp-Password-123!')]
            ));

            $row = $rows[0];
            $stored = DB::table('users')->where('user_id', (int) $row->user_id)->value('person_key');

            $this->assertNotEmpty((string) $row->person_key);
            $this->assertSame(strtolower((string) $row->person_key), strtolower((string) $stored));
            $keys[] = strtolower((string) $row->person_key);
        }

        $this->assertNotSame($keys[0], $keys[1]);
    }

    public function test_admin_http_creation_ignores_any_supplied_person_key(): void
    {
        $admin = $this->makeAdmin();
        $suppliedKey = (string) Str::uuid();
        $email = 'synthetic.p0-13-http@bakas.test';

        $this->actingAs($admin)->withSession($this->activeSession())
            ->post('/admin/users', [
                'email' => $email,
                'display_name' => 'Synthetic HTTP User',
                'role_code' => 'INSTRUCTOR',
                'person_key' => $suppliedKey,
            ])->assertRedirect();

        $user = DB::table('users')->where('email', $email)->first();
        $this->assertNotNull($user, 'Admin HTTP creation should still succeed.');
        $this->assertNotSame($suppliedKey, strtolower((string) $user->person_key));
        $this->assertNotEmpty((string) $user->person_key);
    }
}
