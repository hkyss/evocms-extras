<?php

namespace hkyss\Extras\Tests\Unit;

use hkyss\Extras\Catalog\Catalog;
use hkyss\Extras\Catalog\SnapshotSource;
use hkyss\Extras\Console\Commands\ListCommand;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Installer\InstallerRegistry;
use hkyss\Extras\Installer\InstallPlan;
use hkyss\Extras\Installer\Intent;
use hkyss\Extras\Manager\Mutex;
use hkyss\Extras\Tests\Support\FakeInstaller;
use hkyss\Extras\Tests\Support\LookupOnlySource;
use hkyss\Extras\Tests\Support\TempTree;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class PlanningInstaller extends FakeInstaller
{
    public ?Extra $planned = null;

    public function plan(Extra $extra, Intent $intent, string $version = ''): InstallPlan
    {
        $this->planned = $extra;

        return parent::plan($extra, $intent, $version);
    }
}

class PickingListCommand extends ListCommand
{
    /** @var list<list<string>> */
    public array $choices = [];

    protected function isInteractive(): bool
    {
        return true;
    }

    /**
     * @param list<array{value:string,label?:string,hint?:string,search?:string}> $rows
     * @return list<string>|null
     */
    protected function choose(string $title, array $rows, bool $multiple = true): ?array
    {
        return array_shift($this->choices);
    }

    protected function spin(string $label, callable $work)
    {
        return $work();
    }
}

class ListCommandTest extends TestCase
{
    private TempTree $tree;

    protected function setUp(): void
    {
        $this->tree = TempTree::make('extras-list-command');
    }

    protected function tearDown(): void
    {
        $this->tree->remove();
    }

    public function testAnExtraPickedFromTheListIsPlannedAtItsLatestRelease(): void
    {
        $this->tree->put('catalog.json', (string) json_encode(['schema' => 1, 'extras' => [[
            'coordinate' => 'acme/thing',
            'format' => 'composer',
            'latest_release' => '1.0.0',
            'versions' => ['1.0.0'],
        ]]]));
        $installer = new PlanningInstaller(ExtraFormat::Composer);
        $command = new PickingListCommand(
            new Catalog([
                new SnapshotSource('Bundled snapshot', $this->tree->path('catalog.json')),
                new LookupOnlySource('2.0.0', ['2.0.0', '1.0.0']),
            ]),
            new InstallerRegistry([$installer]),
            new Mutex($this->tree->path('writer.lock'))
        );
        $command->choices = [['acme/thing'], ['install']];
        $command->setLaravel(new class () extends Container {
            public function runningUnitTests(): bool
            {
                return true;
            }
        });
        $application = new Application();
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $application->add($command);

        $application->run(new ArrayInput(['command' => 'extra:list']), new BufferedOutput());

        self::assertSame('2.0.0', $installer->planned?->defaultVersion());
    }
}
