<?php

namespace hkyss\Extras\Installer;

use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Domain\InstalledState;
use hkyss\Extras\Domain\Version;
use hkyss\Extras\Support\Paths;
use hkyss\Extras\Support\PublishedAssets;

class ComposerInstaller implements Installer, EnumeratesInstalled, RecognizesExtras
{
    private Paths $paths;
    private ComposerManifest $manifest;
    private ComposerRunner $runner;

    public function __construct(Paths $paths, ComposerManifest $manifest, ComposerRunner $runner)
    {
        $this->paths = $paths;
        $this->manifest = $manifest;
        $this->runner = $runner;
    }

    public function supports(Extra $extra): bool
    {
        return $extra->format() === ExtraFormat::Composer;
    }

    public function plan(Extra $extra, Intent $intent, string $version = ''): InstallPlan
    {
        $coordinate = (string) $extra->coordinate();
        $this->manifest->read();
        $state = $this->installedState($extra);

        if ($intent === Intent::Remove) {
            return $this->planRemoval($extra, $state);
        }

        $unrequested = !Version::isRequested($version) && $state->isInstalled();
        $keepsConstraint = $unrequested && (!Version::isNumbered($state->constraint()) || !self::hasReleases($extra));
        $constraint = $keepsConstraint ? $state->constraint() : $this->constraint($extra, $version);

        $plan = new InstallPlan(
            $extra->coordinate(),
            ExtraFormat::Composer,
            $intent,
            $constraint,
            $state->constraint()
        );

        if ($intent === Intent::Update && !$state->isInstalled()) {
            $plan->block("'{$coordinate}' is not installed; nothing to update");

            return $plan;
        }

        if ($unrequested && Version::isNewer($state->version(), $constraint)) {
            $plan->warn(sprintf(
                "'%s' %s is newer than %s, the latest release known; pass --use-version to go back",
                $coordinate,
                $state->version(),
                $constraint
            ));

            return $plan;
        }

        if ($keepsConstraint) {
            $plan->warn("'{$coordinate}' stays required as '{$constraint}'; pass --use-version to change that");
        } elseif ($state->isInstalled() && $state->constraint() === $constraint && $intent === Intent::Install) {
            $plan->warn("'{$coordinate}' is already required as '{$constraint}'");
        }

        $unmet = PlatformCheck::unmetPhpRequirement($extra->requires());

        if ($unmet !== null) {
            $plan->forbid("'{$coordinate}' {$unmet}");
        }

        foreach (PlatformCheck::missingExtensions($extra->requires()) as $extension) {
            $plan->forbid("'{$coordinate}' needs the {$extension} extension, which this PHP does not load");
        }

        if (!$keepsConstraint) {
            $plan->step(
                StepKind::ManifestRequire,
                "require {$coordinate}:{$constraint} in " . $this->relative($this->manifest->path()),
                ['coordinate' => $coordinate, 'constraint' => $constraint]
            );
        }

        $this->planComposerRun($plan, $coordinate);

        return $plan;
    }

    public function apply(InstallPlan $plan): Outcome
    {
        return $plan->intent() === Intent::Remove
            ? $this->applyRemoval($plan)
            : $this->applyInstall($plan);
    }

    public function format(): ExtraFormat
    {
        return ExtraFormat::Composer;
    }

    /** @return array<string, InstalledState> */
    public function installed(): array
    {
        $installed = [];

        foreach ($this->manifest->requirements() as $coordinate => $constraint) {
            $installed[$coordinate] = InstalledState::present(
                $this->installedVersion($coordinate) ?? $constraint,
                $constraint
            );
        }

        return $installed;
    }

    public function recognizes(string $coordinate): bool
    {
        return str_starts_with((string) ($this->packageComposer($coordinate)['type'] ?? ''), 'evolutioncms-');
    }

    public function installedState(Extra $extra): InstalledState
    {
        $coordinate = (string) $extra->coordinate();
        $constraint = $this->manifest->constraintFor($coordinate);

        if ($constraint === null) {
            return InstalledState::absent();
        }

        return InstalledState::present($this->installedVersion($coordinate) ?? $constraint, $constraint);
    }

    private function planRemoval(Extra $extra, InstalledState $state): InstallPlan
    {
        $coordinate = (string) $extra->coordinate();

        $plan = new InstallPlan(
            $extra->coordinate(),
            ExtraFormat::Composer,
            Intent::Remove,
            '',
            $state->constraint()
        );

        if (!$state->isInstalled()) {
            $plan->block("'{$coordinate}' is not required in " . $this->relative($this->manifest->path()));

            return $plan;
        }

        $packageComposer = $this->packageComposer($coordinate);

        $this->planAssetRemoval($plan, $coordinate, $packageComposer);
        $this->planProviderRemoval($plan, $packageComposer);

        $plan->step(
            StepKind::ManifestRemove,
            "drop {$coordinate} from " . $this->relative($this->manifest->path()),
            ['coordinate' => $coordinate]
        );

        $this->planComposerRun($plan, $coordinate);

        $plan->step(StepKind::RecordDelete, "forget {$coordinate}", ['coordinate' => $coordinate]);

        return $plan;
    }

    /** @param array<string,mixed> $packageComposer */
    private function planAssetRemoval(InstallPlan $plan, string $coordinate, array $packageComposer): void
    {
        $files = $packageComposer['extra']['laravel']['files'] ?? [];

        if (!is_array($files)) {
            return;
        }

        $packageDir = $this->paths->packageDir($coordinate);
        $publishBase = $this->paths->publishBase();

        foreach ($files as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $source = $packageDir . trim((string) ($entry['source'] ?? ''), '/\\');
            $destination = rtrim($publishBase . trim((string) ($entry['destination'] ?? ''), '/\\'), '/\\');

            $comparison = PublishedAssets::compare($source, $destination);

            foreach ($comparison->identical() as $relative) {
                $path = $destination . DIRECTORY_SEPARATOR . $relative;
                $plan->step(StepKind::FileDelete, 'delete ' . $this->relative($path), ['path' => $path]);
            }

            foreach ($comparison->modified() as $relative) {
                $path = $destination . DIRECTORY_SEPARATOR . $relative;
                $plan->step(StepKind::FileKeep, 'keep (modified) ' . $this->relative($path), ['path' => $path]);
            }

            if ($comparison->hasModified()) {
                $plan->warn(sprintf(
                    '%d published file(s) under %s differ from the package and will be left in place',
                    count($comparison->modified()),
                    $this->relative($destination)
                ));
            }
        }
    }

    /** @param array<string,mixed> $packageComposer */
    private function planProviderRemoval(InstallPlan $plan, array $packageComposer): void
    {
        $providers = $packageComposer['extra']['laravel']['providers'] ?? [];

        if (!is_array($providers)) {
            return;
        }

        foreach ($providers as $provider) {
            if (!is_string($provider) || trim($provider) === '') {
                continue;
            }

            $file = $this->paths->providersDir() . basename(str_replace('\\', '/', trim($provider))) . '.php';

            if (is_file($file)) {
                $plan->step(
                    StepKind::ProviderConfigDelete,
                    'unregister ' . $provider,
                    ['path' => $file, 'provider' => $provider]
                );
            }
        }
    }

    private function planComposerRun(InstallPlan $plan, string $coordinate): void
    {
        $plan->step(
            StepKind::ComposerRun,
            "composer update {$coordinate} --with-dependencies",
            ['coordinate' => $coordinate, 'mode' => 'package']
        );
    }

    private function applyInstall(InstallPlan $plan): Outcome
    {
        $coordinate = (string) $plan->coordinate();
        $snapshot = $this->manifest->snapshot();
        $lock = $this->lock();

        foreach ($plan->stepsOf(StepKind::ManifestRequire) as $step) {
            $this->manifest->require((string) $step->get('coordinate'), (string) $step->get('constraint'));
        }

        $result = $this->runner->updatePackage($coordinate);

        if (!$result->isSuccessful()) {
            $this->manifest->restore($snapshot);

            return Outcome::failure(
                sprintf(
                    'Composer exited with code %d; %s has been rolled back',
                    $result->exitCode(),
                    $this->relative($this->manifest->path())
                ),
                [...ComposerDiagnosis::explain($result->tail()), ...$this->restoreLock($lock)],
                $result->tail()
            );
        }

        return Outcome::success(
            sprintf('%s %s', $coordinate, $plan->intent() === Intent::Update ? 'updated' : 'installed'),
            [],
            $result->tail(4)
        );
    }

    private function applyRemoval(InstallPlan $plan): Outcome
    {
        $coordinate = (string) $plan->coordinate();
        $snapshot = $this->manifest->snapshot();
        $lock = $this->lock();

        // Before Composer rather than after: its post-autoload hook is package:discover, which
        // boots the CMS off the compiled provider list, and a provider file still naming the
        // class this run deletes makes that boot fatal — over a package Composer has by then
        // already taken out of the vendor tree.
        $providers = $this->unregisterProviders($plan);

        $this->manifest->remove($coordinate);

        $result = $this->runner->updatePackage($coordinate);

        if (!$result->isSuccessful()) {
            $this->manifest->restore($snapshot);
            $this->registerProviders($providers);

            return Outcome::failure(
                sprintf(
                    'Composer exited with code %d; %s has been rolled back and nothing was deleted',
                    $result->exitCode(),
                    $this->relative($this->manifest->path())
                ),
                [...ComposerDiagnosis::explain($result->tail()), ...$this->restoreLock($lock)],
                $result->tail()
            );
        }

        if ($this->installedPackage($coordinate) !== null) {
            return $this->keepRequiredPackage($coordinate, $snapshot, $providers, $lock, $result);
        }

        $notes = [];
        $deleted = count($providers);
        $pruned = 0;

        foreach ($plan->stepsOf(StepKind::FileDelete) as $step) {
            $path = (string) $step->get('path');

            if (@unlink($path)) {
                $deleted++;
                $pruned += $this->paths->pruneEmptyDirectories($path, $this->paths->publishBase());
            }
        }

        if ($pruned > 0) {
            $notes[] = sprintf('%d empty directory(s) removed with them', $pruned);
        }

        $kept = $plan->stepsOf(StepKind::FileKeep);

        if ($kept !== []) {
            $notes[] = sprintf('%d modified file(s) left on disk:', count($kept));

            foreach (array_slice($kept, 0, 10) as $step) {
                $notes[] = '  ' . $this->relative((string) $step->get('path'));
            }

            if (count($kept) > 10) {
                $notes[] = sprintf('  … and %d more', count($kept) - 10);
            }
        }

        return Outcome::success(
            sprintf('%s removed (%d file(s) deleted)', $coordinate, $deleted),
            $notes,
            $result->tail(4)
        );
    }

    /** @param array<string,string> $providers */
    private function keepRequiredPackage(
        string $coordinate,
        ?string $snapshot,
        array $providers,
        ?string $lock,
        ComposerResult $result
    ): Outcome {
        $dependants = $this->dependants($coordinate);

        $this->manifest->restore($snapshot);
        $this->registerProviders($providers);

        return Outcome::failure(
            sprintf(
                '%s was not removed: %s; %s has been rolled back and nothing was deleted',
                $coordinate,
                $dependants === []
                    ? 'Composer kept it installed'
                    : 'it is still required by ' . implode(', ', $dependants),
                $this->relative($this->manifest->path())
            ),
            $this->restoreLock($lock),
            $result->tail()
        );
    }

    /** @return list<string> */
    private function dependants(string $coordinate): array
    {
        $rootFile = $this->paths->core() . 'composer.json';
        $packages = [
            ['name' => $this->relative($rootFile)] + $this->decodeFile($rootFile),
            ...$this->installedPackages(),
        ];
        $dependants = [];

        foreach ($packages as $package) {
            $required = array_change_key_case((array) ($package['require'] ?? []));

            if (isset($required[strtolower($coordinate)])) {
                $dependants[] = (string) ($package['name'] ?? '');
            }
        }

        return $dependants;
    }

    /**
     * Taken out now and returned by path so a Composer run that fails can put them back; the
     * compiled list goes with them, because it is what the next boot reads.
     *
     * @return array<string,string>
     */
    private function unregisterProviders(InstallPlan $plan): array
    {
        $removed = [];

        foreach ($plan->stepsOf(StepKind::ProviderConfigDelete) as $step) {
            $path = (string) $step->get('path');
            $contents = @file_get_contents($path);

            if (is_string($contents) && @unlink($path)) {
                $removed[$path] = $contents;
            }
        }

        if ($removed !== []) {
            @unlink($this->paths->compiledProviders());
        }

        return $removed;
    }

    /** @param array<string,string> $providers */
    private function registerProviders(array $providers): void
    {
        foreach ($providers as $path => $contents) {
            @file_put_contents($path, $contents);
        }

        if ($providers !== []) {
            @unlink($this->paths->compiledProviders());
        }
    }

    private function constraint(Extra $extra, string $version): string
    {
        if (Version::isRequested($version)) {
            return trim($version);
        }

        return self::hasReleases($extra) ? $extra->defaultVersion() : '*';
    }

    private static function hasReleases(Extra $extra): bool
    {
        return $extra->latestVersion() !== '' || $extra->versions() !== [];
    }

    /** @return array<string,mixed> */
    private function packageComposer(string $coordinate): array
    {
        return $this->decodeFile($this->paths->packageDir($coordinate) . 'composer.json');
    }

    private function installedVersion(string $coordinate): ?string
    {
        $version = (string) ($this->installedPackage($coordinate)['version'] ?? '');

        return $version !== '' ? $version : null;
    }

    /** @return array<string,mixed>|null */
    private function installedPackage(string $coordinate): ?array
    {
        foreach ($this->installedPackages() as $package) {
            if (strcasecmp((string) ($package['name'] ?? ''), $coordinate) === 0) {
                return $package;
            }
        }

        return null;
    }

    /** @return list<array<string,mixed>> */
    private function installedPackages(): array
    {
        $decoded = $this->decodeFile($this->paths->installedJson());
        $packages = $decoded['packages'] ?? $decoded;

        return is_array($packages) ? array_values(array_filter($packages, 'is_array')) : [];
    }

    /** @return array<string,mixed> */
    private function decodeFile(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        $decoded = json_decode((string) @file_get_contents($file), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function lockPath(): string
    {
        return $this->paths->core() . 'composer.lock';
    }

    private function lock(): ?string
    {
        $path = $this->lockPath();

        return is_file($path) ? (string) @file_get_contents($path) : null;
    }

    /**
     * Composer writes the lock before it downloads, so a run that failed can leave the change in
     * it, and the next install would bring back what was rolled back.
     *
     * @return list<string>
     */
    private function restoreLock(?string $previous): array
    {
        $path = $this->lockPath();
        $lock = $this->relative($path);

        if ($this->lock() === $previous) {
            return [];
        }

        if ($previous === null) {
            @unlink($path);

            return [sprintf('%s was not there before and has been deleted', $lock)];
        }

        if (@file_put_contents($path, $previous) === false) {
            return [sprintf('%s could not be restored and still holds the change', $lock)];
        }

        if ($this->runner->installFromLock()->isSuccessful()) {
            return [sprintf('%s and the vendor directory have been restored', $lock)];
        }

        return [sprintf(
            '%s has been restored, but composer install failed and the vendor directory does not match it; '
            . 'run composer install in core/',
            $lock
        )];
    }

    private function relative(string $path): string
    {
        $base = $this->paths->base();

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
