<?php

namespace hkyss\Extras\Tests\Unit;

use hkyss\Extras\Catalog\Catalog;
use hkyss\Extras\Catalog\SnapshotSource;
use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Domain\Version;
use hkyss\Extras\Installer\ComposerInstaller;
use hkyss\Extras\Installer\ComposerManifest;
use hkyss\Extras\Installer\ComposerRunner;
use hkyss\Extras\Installer\InstallPlan;
use hkyss\Extras\Installer\Intent;
use hkyss\Extras\Installer\StepKind;
use hkyss\Extras\Support\Paths;
use hkyss\Extras\Tests\Support\LookupOnlySource;
use hkyss\Extras\Tests\Support\TempTree;
use PHPUnit\Framework\TestCase;

class ComposerVersionChoiceTest extends TestCase
{
    private TempTree $tree;

    protected function setUp(): void
    {
        $this->tree = TempTree::make('extras-composer-versions');
        $this->tree->directory('core/vendor');
    }

    protected function tearDown(): void
    {
        $this->tree->remove();
    }

    public function testReleasesComeFromTheLiveSourceRatherThanTheSnapshot(): void
    {
        $this->tree->put('catalog.json', (string) json_encode(['schema' => 1, 'extras' => [[
            'coordinate' => 'acme/thing',
            'format' => 'composer',
            'description' => 'From the snapshot',
            'latest_release' => '1.0.0',
            'versions' => ['1.0.0'],
        ]]]));
        $catalog = new Catalog([
            new SnapshotSource('Bundled snapshot', $this->tree->path('catalog.json')),
            new LookupOnlySource('2.0.0', ['2.0.0', '1.0.0']),
        ]);

        $current = $catalog->current($catalog->find(Coordinate::parse('acme/thing')) ?? $this->fail('not listed'));

        self::assertSame('2.0.0', $current->defaultVersion());
        self::assertSame(['2.0.0', '1.0.0'], $current->versions());
        self::assertSame('From the snapshot', $current->description());
    }

    public function testTheSnapshotAnswersWhenNoLiveSourceDoes(): void
    {
        $listed = new Extra(Coordinate::parse('acme/thing'), ExtraFormat::Composer, latestVersion: '1.0.0');

        self::assertSame('1.0.0', (new Catalog([new LookupOnlySource()]))->current($listed)->defaultVersion());
    }

    public function testNothingIsDowngradedUnasked(): void
    {
        $plan = $this->plan('2.0.0', '2.0.0', '1.0.0');

        self::assertTrue($plan->isEmpty());
        self::assertNotSame([], $plan->warnings());
    }

    public function testADowngradeAskedForIsPlanned(): void
    {
        self::assertSame('1.0.0', $this->required($this->plan('2.0.0', '2.0.0', '1.0.0', '1.0.0')));
    }

    public function testAnExactPinMovesToTheNewerRelease(): void
    {
        self::assertSame('2.0.0', $this->required($this->plan('1.0.0', '1.0.0', '2.0.0')));
    }

    /** @dataProvider constraintsWrittenByHand */
    public function testAConstraintThatIsNotAPinIsKept(string $constraint): void
    {
        $plan = $this->plan($constraint, '1.4.0', '2.0.0');

        self::assertSame([], $plan->stepsOf(StepKind::ManifestRequire));
        self::assertCount(1, $plan->stepsOf(StepKind::ComposerRun));
    }

    /** @return array<string, array{string}> */
    public static function constraintsWrittenByHand(): array
    {
        return ['caret' => ['^1.0'], 'wildcard' => ['1.*'], 'branch' => ['dev-main'], 'either' => ['^1.0 || ^2.0']];
    }

    public function testAPackageNoSourceKnowsKeepsItsPin(): void
    {
        $plan = $this->plan('1.0.0', '1.0.0', '');

        self::assertSame([], $plan->stepsOf(StepKind::ManifestRequire));
        self::assertCount(1, $plan->stepsOf(StepKind::ComposerRun));
    }

    public function testPrereleasesAreNotTheLatestRelease(): void
    {
        self::assertTrue(Version::isPrerelease('2.0.0-RC1'));
        self::assertTrue(Version::isPrerelease('dev-main'));
        self::assertFalse(Version::isPrerelease('v2.0.0'));
        self::assertTrue(Version::isNewer('v1.10.0', '1.9.0'));
    }

    private function plan(string $constraint, string $installed, string $latest, string $requested = ''): InstallPlan
    {
        $this->tree->put('core/custom/composer.json', (string) json_encode(['require' => ['acme/thing' => $constraint]]));
        $this->tree->put('core/vendor/composer/installed.json', (string) json_encode([
            'packages' => [['name' => 'acme/thing', 'version' => $installed]],
        ]));
        $paths = new Paths($this->tree->path('core'), $this->tree->path());

        $installer = new ComposerInstaller(
            $paths,
            new ComposerManifest($paths->customManifest()),
            new ComposerRunner($paths)
        );

        return $installer->plan(
            new Extra(Coordinate::parse('acme/thing'), ExtraFormat::Composer, latestVersion: $latest),
            Intent::Update,
            $requested
        );
    }

    private function required(InstallPlan $plan): mixed
    {
        return $plan->stepsOf(StepKind::ManifestRequire)[0]->get('constraint');
    }
}
