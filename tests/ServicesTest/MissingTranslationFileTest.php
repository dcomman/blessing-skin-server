<?php

namespace Tests;

use App\Services\Translations\Yaml;

class MissingTranslationFileTest extends TestCase
{
    // #685: missing locale file must return [] instead of throwing
    public function testMissingFileReturnsEmptyArray()
    {
        $this->assertSame([], app(Yaml::class)->parse('/nonexistent/path/definitely-missing.yaml'));
    }
}
