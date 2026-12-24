<?php

namespace hkyss\Extras\Tests\Unit;

use hkyss\Extras\Catalog\Catalog;
use hkyss\Extras\Console\Commands\AbstractExtraCommand;
use hkyss\Extras\Console\Commands\RemoveCommand;
use hkyss\Extras\Console\Commands\UpdateCommand;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Domain\InstalledState;
use hkyss\Extras\Installer\InstallerRegistry;
use hkyss\Extras\Manager\Mutex;
use hkyss\Extras\Tests\Support\FakeInstaller;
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
    private function execute(string $class, array $input): array
    {
        $command = new $class(
            new Catalog(),
            new InstallerRegistry([
                new FakeInstaller(ExtraFormat::Legacy, ['old/plugin' => InstalledState::present('1.0')]),
            ]),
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
