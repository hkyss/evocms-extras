<?php

namespace hkyss\Extras\Tests\Unit;

use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Installer\ComposerInstaller;
use hkyss\Extras\Installer\ComposerManifest;
use hkyss\Extras\Installer\ComposerResult;
use hkyss\Extras\Installer\ComposerRunner;
use hkyss\Extras\Installer\InstallPlan;
use hkyss\Extras\Installer\Intent;
use hkyss\Extras\Installer\Outcome;
use hkyss\Extras\Installer\StepKind;
use hkyss\Extras\Support\Paths;
use hkyss\Extras\Tests\Support\TempTree;
use PHPUnit\Framework\TestCase;

class LockWritingRunner extends ComposerRunner
{
    /** @var list<string> */
    public array $commands = [];

    public string $lockAtInstall = '';

    public function __construct(private readonly Paths $site, private readonly int $installExitCode)
    {
        parent::__construct($site);
    }

    /** @param array<string,mixed> $arguments */
    public function run(array $arguments): ComposerResult
    {
        $this->commands[] = (string) $arguments['command'];
        $lock = $this->site->core() . 'composer.lock';

        if ($arguments['command'] === 'update') {
            file_put_contents($lock, 'changed');

            return new ComposerResult(1, ['download failed']);
        }

        $this->lockAtInstall = (string) file_get_contents($lock);

        return new ComposerResult($this->installExitCode, []);
    }
}

class ComposerRollbackTest extends TestCase
{
    private TempTree $tree;

    protected function setUp(): void
    {
        $this->tree = TempTree::make('extras-composer-rollback');
        $this->tree->put('core/composer.lock', 'before');
    }

    protected function tearDown(): void
    {
        $this->tree->remove();
    }

    /** @dataProvider intents */
    public function testAFailedRunPutsTheLockBackAndReinstallsFromIt(Intent $intent): void
    {
        [$outcome, $runner] = $this->attempt($intent, 0);

        self::assertFalse($outcome->isSuccessful());
        self::assertSame('before', file_get_contents($this->tree->path('core/composer.lock')));
        self::assertSame(['update', 'install'], $runner->commands);
        self::assertSame('before', $runner->lockAtInstall);
    }

    /** @return array<string, array{Intent}> */
    public static function intents(): array
    {
        return ['install' => [Intent::Install], 'remove' => [Intent::Remove]];
    }

    public function testAReinstallThatFailsIsSaid(): void
    {
        [$outcome] = $this->attempt(Intent::Install, 1);

        self::assertStringContainsString('run composer install', implode(' ', $outcome->notes()));
    }

    /** @return array{Outcome, LockWritingRunner} */
    private function attempt(Intent $intent, int $installExitCode): array
    {
        $paths = new Paths($this->tree->path('core'), $this->tree->path());
        $runner = new LockWritingRunner($paths, $installExitCode);
        $plan = new InstallPlan(Coordinate::parse('vendor/package'), ExtraFormat::Composer, $intent);

        if ($intent === Intent::Install) {
            $plan->step(StepKind::ManifestRequire, 'require', ['coordinate' => 'vendor/package', 'constraint' => '1.0']);
        }

        $installer = new ComposerInstaller($paths, new ComposerManifest($paths->customManifest()), $runner);

        return [$installer->apply($plan), $runner];
    }
}
