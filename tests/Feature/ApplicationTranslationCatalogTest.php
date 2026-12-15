<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApplicationTranslationCatalogTest extends TestCase
{
    public static function locales(): array
    {
        return [['de'], ['en'], ['fr'], ['ar']];
    }

    #[DataProvider('locales')]
    public function test_laravel_resolves_every_application_catalog_in_the_requested_language(string $locale): void
    {
        $files = glob(base_path('lang/'.$locale.'/*.php'));
        $this->assertNotEmpty($files);
        $missing = [];
        foreach ($files as $file) {
            $group = basename($file, '.php');
            $resolved = app('translator')->get($group, [], $locale, false);
            if (! is_array($resolved)) {
                $missing[] = $group;
                continue;
            }

            $catalog = require $file;
            $this->assertSame($resolved, array_replace_recursive($resolved, $catalog), $locale.'/'.$group);
        }
        $this->assertSame([], $missing, 'Missing Laravel catalogs for '.$locale);
    }
}
