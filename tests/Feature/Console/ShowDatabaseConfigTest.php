<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ShowDatabaseConfigTest extends TestCase
{
    public function test_prints_one_value_per_line_without_altering_the_password(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => 'db',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.database' => 'zeniith',
            'database.connections.mysql.username' => 'zeniith',
            'database.connections.mysql.password' => 'p<info>a ss$1</info>',
        ]);

        Artisan::call('panel:db-config');

        $this->assertSame(
            ['mysql', 'db', '3306', 'zeniith', 'zeniith', 'p<info>a ss$1</info>', ''],
            array_slice(preg_split('/\R/', Artisan::output()), 0, 7),
        );
    }

    public function test_a_missing_sqlite_file_means_there_is_nothing_to_save(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => storage_path('framework/testing/missing.sqlite'),
        ]);

        Artisan::call('panel:db-config');

        $this->assertStringStartsWith('none', Artisan::output());
    }
}
