<?php

namespace Tests\Feature\Environment;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestingDatabaseTest extends TestCase
{
    public function test_phpunit_uses_separate_mysql_database(): void
    {
        $this->assertSame(
            'testing',
            app()->environment()
        );

        $this->assertSame(
            'mysql',
            config('database.default')
        );

        $this->assertSame(
            'social_ai_saas_test',
            DB::connection()->getDatabaseName()
        );
    }
}
