<?php

namespace hkyss\Extras\Tests\Unit;

use PHPUnit\Framework\TestCase;

class ModuleScriptTest extends TestCase
{
    public function testNothingIsPutInsideAnAttributeWithoutEscapingQuotes(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/module.js');

        self::assertSame(0, preg_match_all('~[\w-]="\$\{this\.text\(~', $script));
    }
}
