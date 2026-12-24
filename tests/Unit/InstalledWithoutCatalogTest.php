<?php

namespace hkyss\Extras\Tests\Unit;

use hkyss\Extras\Catalog\Catalog;
use hkyss\Extras\Console\Commands\AbstractExtraCommand;
use hkyss\Extras\Console\Commands\InstallCommand;
use hkyss\Extras\Console\Commands\RemoveCommand;
use hkyss\Extras\Console\Commands\UpdateCommand;
use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Domain\InstalledState;
use hkyss\Extras\Installer\ComposerInstaller;
use hkyss\Extras\Installer\ComposerManifest;
use hkyss\Extras\Installer\ComposerRunner;
use hkyss\Extras\Installer\Installer;
use hkyss\Extras\Installer\InstallerRegistry;
use hkyss\Extras\Manager\Mutex;
use hkyss\Extras\Support\Paths;
use hkyss\Extras\Tests\Support\FakeInstaller;
use hkyss\Extras\Tests\Support\LookupOnlySource;
use hkyss\Extras\Tests\Support\TempTree;
use Illuminate\Console\Command;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class InstalledWithoutCatalogTest extends TestCase
{
    private TempTree $locks;

    protected function setUp(): void
    {
        $this->locks = TempTree::make('extras-without-catalog');
    }

    protected function tearDown(): void
    {
        $this->locks->remove();
    }

    public function testAnExtraNoSourceAnswersForCanBeRemoved(): void
    {
        [$status, $output] = $this->execute(RemoveCommand::class, ['coordinates' => ['old/plugin'], '--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $status, $output);
    }

    public function testAnUpdateOfEverythingDoesNotSkipIt(): void
    {
        [$status, $output] = $this->execute(UpdateCommand::class, ['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('old/plugin', $output);
    }

    public function testAnAskedForVersionIsNotJudgedByTheNewestRelease(): void
    {
        $listed = new class () extends LookupOnlySource {
            public function all(): array
            {
                return [new Extra(Coordinate::parse('acme/thing'), ExtraFormat::Composer)];
            }
        };
        $catalog = new Catalog([$listed, new LookupOnlySource('2.0.0', requires: ['php' => '>=99'])]);
        $this->locks->directory('core');
        $paths = new Paths($this->locks->path('core'), $this->locks->path());
        $composer = new ComposerInstaller($paths, new ComposerManifest($paths->customManifest()), new ComposerRunner($paths));
        $input = ['coordinates' => ['acme/thing'], '--dry-run' => true];

        [$latest] = $this->execute(InstallCommand::class, $input, $catalog, $composer);
        [$pinned] = $this->execute(
            InstallCommand::class,
            $input + ['--use-version' => '1.0.0'],
            $catalog,
            $composer
        );

        self::assertSame(Command::FAILURE, $latest);
        self::assertSame(Command::SUCCESS, $pinned);
    }

    public function testWhatIsNotInstalledIsStillNotFound(): void
    {
        [$status] = $this->execute(RemoveCommand::class, ['coordinates' => ['no/such'], '--dry-run' => true]);

        self::assertSame(Command::FAILURE, $status);
    }

    /**
     * @param class-string<AbstractExtraCommand> $class
     * @param array<string,mixed>      $input
     * @return array{int, string}
     */
    private function execute(
        string $class,
        array $input,
        Catalog $catalog = new Catalog(),
        ?Installer $composer = null
    ): array {
        $command = new $class(
            $catalog,
            new InstallerRegistry(array_filter([
                new FakeInstaller(ExtraFormat::Legacy, ['old/plugin' => InstalledState::present('1.0')]),
                $composer,
            ])),
            new Mutex($this->locks->path('writer.lock'))
        );
        $command->setLaravel(new class () extends Container {
            public function runningUnitTests(): bool
            {
                return true;
            }
        });
        $output = new BufferedOutput();
        $arguments = new ArrayInput($input);
        $arguments->setInteractive(false);

        return [$command->run($arguments, $output), $output->fetch()];
    }
}
