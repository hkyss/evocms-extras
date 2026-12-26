<?php

namespace hkyss\Extras\Tests\Unit;

use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Exceptions\ExtrasException;
use hkyss\Extras\Installer\ComposerInstaller;
use hkyss\Extras\Installer\ComposerManifest;
use hkyss\Extras\Installer\ComposerRunner;
use hkyss\Extras\Installer\Intent;
use hkyss\Extras\Support\Paths;
use hkyss\Extras\Tests\Support\TempTree;
use PHPUnit\Framework\TestCase;

class BrokenManifestTest extends TestCase
{
    private const BROKEN = '{"require": {"acme/other": "1.0"},';

    private TempTree $tree;

    private Paths $paths;

    protected function setUp(): void
    {
        $this->tree = TempTree::make('extras-broken-manifest');
        $this->tree->directory('core/vendor');
        $this->tree->put('core/custom/composer.json', self::BROKEN);
        $this->paths = new Paths($this->tree->path('core'), $this->tree->path());
    }

    protected function tearDown(): void
    {
        $this->tree->remove();
    }

    /** @dataProvider intents */
    public function testNothingIsPlannedOverAManifestThatDoesNotDecode(Intent $intent): void
    {
        $installer = new ComposerInstaller(
            $this->paths,
            new ComposerManifest($this->paths->customManifest()),
            new ComposerRunner($this->paths)
        );

        $this->expectException(ExtrasException::class);
        $this->expectExceptionMessage('not valid JSON');

        $installer->plan(new Extra(Coordinate::parse('acme/thing'), ExtraFormat::Composer), $intent);
    }

    /** @return array<string, array{Intent}> */
    public static function intents(): array
    {
        return ['install' => [Intent::Install], 'update' => [Intent::Update], 'remove' => [Intent::Remove]];
    }

    public function testItIsNeverWrittenOver(): void
    {
        $manifest = new ComposerManifest($this->paths->customManifest());

        try {
            $manifest->require('acme/thing', '1.0');
            self::fail('the manifest was written');
        } catch (ExtrasException) {
        }

        self::assertSame(self::BROKEN, file_get_contents($this->paths->customManifest()));
    }

    public function testListingWhatIsInstalledStillAnswers(): void
    {
        self::assertSame([], (new ComposerManifest($this->paths->customManifest()))->requirements());
    }
}
