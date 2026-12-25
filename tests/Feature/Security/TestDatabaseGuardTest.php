<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TestDatabaseGuardTest extends TestCase
{
    public function test_tests_run_against_the_disposable_bakas_test_database(): void
    {
        $this->assertSame('bakas_test', DB::connection()->getDatabaseName());
        $this->assertSame('testing', app()->environment());
    }

    public function test_guard_rejects_any_other_database_name(): void
    {
        foreach (['bakas', 'master', 'bakas_prod', '', null, 'BAKAS_TEST'] as $name) {
            try {
                TestCase::assertSafeTestDatabaseName($name);
                $this->fail('Guard accepted unsafe database name: '.var_export($name, true));
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('bakas_test', $e->getMessage());
            }
        }
    }

    public function test_guard_accepts_bakas_test(): void
    {
        TestCase::assertSafeTestDatabaseName('bakas_test');
        $this->addToAssertionCount(1);
    }
}
