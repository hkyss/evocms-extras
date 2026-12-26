<?php

namespace hkyss\Extras\Takeover;

use hkyss\Extras\Catalog\Catalog;
use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;
use hkyss\Extras\Installer\InstallerRegistry;
use hkyss\Extras\Installer\PlatformCheck;
use hkyss\Extras\Legacy\ElementType;
use hkyss\Extras\Record\InstallRecordStore;

class TakeoverPlanner
{
    /** The legacy manager is renamed on every site whose manager speaks something else. */
    private const LEGACY_MANAGER = 'assets/modules/store/core.php';

    /** A template or a chunk switched off is a page that stops working, so only the three that execute code. */
    private const SCOPE = [ElementType::Plugin, ElementType::Module, ElementType::Snippet];

    private Catalog $catalog;
    private SiteElements $site;
    private InstallRecordStore $records;
    private InstallerRegistry $installers;
    /** @var array<string,string> */
    private array $replacements;
    /** @var list<string> */
    private array $ignored;
    /** @var array<string,Extra>|null */
    private ?array $index = null;

    /**
     * @param array<string,string> $replacements
     * @param list<string>         $ignored
     */
    public function __construct(
        Catalog $catalog,
        SiteElements $site,
        InstallRecordStore $records,
        InstallerRegistry $installers,
        array $replacements = [],
        array $ignored = []
    ) {
        $this->catalog = $catalog;
        $this->site = $site;
        $this->records = $records;
        $this->installers = $installers;
        $this->replacements = $replacements;
        $this->ignored = $ignored;
    }

    public function plan(): TakeoverPlan
    {
        $steps = [];
        $skipped = [];
        $candidates = [];
        $manager = $this->legacyManager();

        foreach ($manager as $module) {
            $steps[] = TakeoverStep::retire($module, 'this package is the manager now');
        }

        foreach ($this->loose($this->keysOf($manager)) as $element) {
            $refusal = $this->refuse($element);

            if ($refusal !== null) {
                $skipped[] = TakeoverStep::skip($element, $refusal);

                continue;
            }

            $extra = $this->match($element);

            if ($extra === null) {
                $skipped[] = TakeoverStep::skip($element, 'nothing in the catalog answers to the name');

                continue;
            }

            $key = $extra->coordinate()->key();
            $candidates[$key]['extra'] = $extra;
            $candidates[$key]['elements'][] = $element;
        }

        ksort($candidates);

        foreach ($candidates as $candidate) {
            array_push($steps, ...$this->steps($candidate['extra'], $candidate['elements']));
        }

        return new TakeoverPlan(array_merge($steps, $skipped));
    }

    /** @return list<SiteElement> */
    private function legacyManager(): array
    {
        return array_values(array_filter(
            $this->site->including(ElementType::Module, self::LEGACY_MANAGER),
            static fn (SiteElement $module) => !$module->isDisabled()
        ));
    }

    /**
     * A disabled row is left where it is: somebody switched it off, and a takeover is not the
     * place to decide it should come back.
     *
     * @param array<string,bool> $spokenFor
     * @return list<SiteElement>
     */
    private function loose(array $spokenFor): array
    {
        $owned = $this->owned();
        $loose = [];

        foreach (self::SCOPE as $type) {
            foreach ($this->site->listing($type) as $element) {
                $key = $element->key();

                if ($element->isDisabled() || isset($spokenFor[$key]) || isset($owned[$key])) {
                    continue;
                }

                $loose[] = $element;
            }
        }

        return $loose;
    }

    /** Why this row is not a candidate, or null when it is one. */
    private function refuse(SiteElement $element): ?string
    {
        foreach ($this->ignored as $name) {
            if (mb_strtolower($name) === mb_strtolower($element->name())) {
                return 'the configuration keeps it out of a takeover';
            }
        }

        // Every installer of the legacy format writes the version in bold ahead of the
        // description; an element typed into the manager by hand carries none.
        return $element->version() === ''
            ? 'no package wrote it: its description carries no version'
            : null;
    }

    /**
     * @param list<SiteElement> $elements
     * @return list<TakeoverStep>
     */
    private function steps(Extra $extra, array $elements): array
    {
        if ($this->installers->stateOf($extra)->isInstalled()) {
            $reason = sprintf('%s is installed and does its job', $extra->coordinate());

            return array_map(
                static fn (SiteElement $element) => TakeoverStep::retire($element, $reason),
                $elements
            );
        }

        $extra = $this->catalog->current($extra);
        $unmet = $this->unmet($extra);

        if ($unmet !== null) {
            return array_map(static fn (SiteElement $element) => TakeoverStep::skip($element, $unmet), $elements);
        }

        return [$extra->format() === ExtraFormat::Legacy
            ? TakeoverStep::adopt($extra, $elements, $this->versionOn($extra, $elements))
            : TakeoverStep::replace($extra, $elements)];
    }

    /**
     * A replacement this installation could not install is left out of the plan rather than
     * failing it, and the row it would have replaced is better off running.
     */
    private function unmet(Extra $extra): ?string
    {
        $php = PlatformCheck::unmetPhpRequirement($extra->requires());

        if ($php !== null) {
            return sprintf('%s %s', $extra->coordinate(), $php);
        }

        foreach (PlatformCheck::missingExtensions($extra->requires()) as $extension) {
            return sprintf('%s needs the %s extension, which this PHP does not load', $extra->coordinate(), $extension);
        }

        return null;
    }

    /**
     * @param list<SiteElement> $elements
     */
    private function versionOn(Extra $extra, array $elements): string
    {
        $versions = $extra->versions() ?: $this->catalog->tags($extra->coordinate());

        foreach ($elements as $element) {
            foreach ($versions as $version) {
                if (ltrim($version, 'vV') === ltrim($element->version(), 'vV')) {
                    return $version;
                }
            }
        }

        return '';
    }

    private function match(SiteElement $element): ?Extra
    {
        $name = mb_strtolower($element->name());

        foreach ($this->replacements as $from => $coordinate) {
            if (mb_strtolower((string) $from) !== $name) {
                continue;
            }

            $parsed = Coordinate::tryParse((string) $coordinate);

            return $parsed === null ? null : $this->catalog->find($parsed);
        }

        return $this->index()[$name] ?? null;
    }

    /**
     * @return array<string,Extra>
     */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $index = [];

        foreach ($this->catalog->curated() as $extra) {
            foreach ([$extra->title(), $extra->coordinate()->name()] as $name) {
                $key = mb_strtolower(trim($name));

                if ($key !== '' && !isset($index[$key])) {
                    $index[$key] = $extra;
                }
            }
        }

        return $this->index = $index;
    }

    /**
     * @return array<string,bool>
     */
    private function owned(): array
    {
        $owned = [];

        foreach ($this->records->all() as $record) {
            foreach ($record->elementList() as $element) {
                $type = ElementType::tryFrom((string) ($element['type'] ?? ''));

                if ($type !== null) {
                    $owned[$type->value . '/' . mb_strtolower((string) ($element['name'] ?? ''))] = true;
                }
            }
        }

        return $owned;
    }

    /**
     * @param list<SiteElement> $elements
     * @return array<string,bool>
     */
    private function keysOf(array $elements): array
    {
        $keys = [];

        foreach ($elements as $element) {
            $keys[$element->key()] = true;
        }

        return $keys;
    }
}
