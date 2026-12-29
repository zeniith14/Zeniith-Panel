<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ItalianTranslationsTest extends TestCase
{
    #[DataProvider('frameworkFiles')]
    public function test_every_framework_message_has_an_italian_translation(string $file): void
    {
        $english = require dirname(__DIR__, 2)."/vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php";
        $italianPath = dirname(__DIR__, 2)."/lang/it/{$file}.php";

        $this->assertFileExists($italianPath);

        $keys = array_keys(Arr::dot(Arr::except($english, ['custom', 'attributes'])));
        $missing = array_diff($keys, array_keys(Arr::dot(require $italianPath)));

        $this->assertSame([], array_values($missing));
    }

    /** @return array<string, array{string}> */
    public static function frameworkFiles(): array
    {
        return [
            'validation' => ['validation'],
            'auth' => ['auth'],
            'passwords' => ['passwords'],
            'pagination' => ['pagination'],
        ];
    }

    public function test_validation_errors_are_written_in_italian(): void
    {
        app()->setLocale('it');

        $errors = Validator::make([], ['name' => ['required']])->errors();

        $this->assertSame('Il campo nome è obbligatorio.', $errors->first('name'));
    }
}
