<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PoliciesTest extends TestCase
{
    public function test_user_policy_allows_only_administrators(): void
    {
        $make = static function (string $role): User {
            $user = new User;
            $user->role_code = $role;

            return $user;
        };

        $admin = $make('ADMINISTRATOR');
        $instructor = $make('INSTRUCTOR');
        $student = $make('STUDENT');
        $registrar = $make('REGISTRAR');

        $this->assertInstanceOf(UserPolicy::class, Gate::getPolicyFor(User::class));

        foreach ([$admin] as $actor) {
            $this->assertTrue(Gate::forUser($actor)->allows('viewAny', User::class));
            $this->assertTrue(Gate::forUser($actor)->allows('view', $admin));
            $this->assertTrue(Gate::forUser($actor)->allows('create', User::class));
            $this->assertTrue(Gate::forUser($actor)->allows('update', $admin));
            $this->assertTrue(Gate::forUser($actor)->allows('resetMfa', $admin));
        }

        foreach ([$instructor, $student, $registrar] as $actor) {
            $this->assertFalse(Gate::forUser($actor)->allows('viewAny', User::class));
            $this->assertFalse(Gate::forUser($actor)->allows('view', $admin));
            $this->assertFalse(Gate::forUser($actor)->allows('create', User::class));
            $this->assertFalse(Gate::forUser($actor)->allows('update', $admin));
            $this->assertFalse(Gate::forUser($actor)->allows('resetMfa', $admin));
        }
    }

    public function test_documented_authorization_equivalent_exists(): void
    {
        $doc = (string) file_get_contents(base_path('docs/implementation/AUTHORIZATION.md'));

        $this->assertStringContainsString('UserPolicy', $doc);
        $this->assertStringContainsString('usp_RecordGradeChangeDecision', $doc);
        $this->assertStringContainsString('usp_IssueGradeSlip', $doc);
        $this->assertStringContainsString('EnforceSessionPolicy', $doc);
        $this->assertStringContainsString('RecoveryCodeMatcher', $doc);
    }
}
