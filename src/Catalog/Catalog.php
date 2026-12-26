<?php

namespace hkyss\Extras\Catalog;

use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;

class Catalog
{
    /** @var list<CatalogSource> */
    private array $sources;
    /** @var list<Extra>|null */
    private ?array $merged = null;
    /** @var list<Extra>|null */
    private ?array $curated = null;

    /** @param list<CatalogSource> $sources */
    public function __construct(array $sources = [])
    {
        $this->sources = $sources;
    }

    public function addSource(CatalogSource $source): void
    {
        $this->sources[] = $source;
        $this->merged = null;
        $this->curated = null;
    }

    /** @return list<CatalogSource> */
    public function sources(): array
    {
        return $this->sources;
    }

    /** @return list<Extra> */
    public function all(): array
    {
        return $this->merged ??= self::merge($this->sources);
    }

    /** @return list<Extra> */
    public function curated(): array
    {
        return $this->curated ??= self::merge(array_filter(
            $this->sources,
            static fn (CatalogSource $source) => $source instanceof CuratedSource
        ));
    }

    /**
     * @param array<int, CatalogSource> $sources
     * @return list<Extra>
     */
    private static function merge(array $sources): array
    {
        $byKey = [];

        foreach ($sources as $source) {
            foreach ($source->all() as $extra) {
                $key = $extra->coordinate()->key();

                if (!isset($byKey[$key])) {
                    $byKey[$key] = $extra;
                }
            }
        }

        $merged = array_values($byKey);
        usort($merged, static fn (Extra $a, Extra $b) => strcmp($a->coordinate()->key(), $b->coordinate()->key()));

        return $merged;
    }

    public function listed(Coordinate $coordinate): ?Extra
    {
        foreach ($this->all() as $extra) {
            if ($extra->coordinate()->equals($coordinate)) {
                return $extra;
            }
        }

        return null;
    }

    /** Falls back to per-source lookup so a coordinate missing from the snapshot still resolves. */
    public function find(Coordinate $coordinate): ?Extra
    {
        $listed = $this->listed($coordinate);

        if ($listed !== null) {
            return $listed;
        }

        foreach ($this->sources as $source) {
            $found = $source->find($coordinate);

            if ($found !== null) {
                return $found->fromSource($source->name());
            }
        }

        return null;
    }

    /** The curated listing may be months old, so releases are read from where Composer will get them. */
    public function current(Extra $extra): Extra
    {
        if ($extra->format() !== ExtraFormat::Composer) {
            return $extra;
        }

        foreach ($this->sources as $source) {
            if ($source instanceof SnapshotSource) {
                continue;
            }

            $live = $source->find($extra->coordinate());

            if ($live !== null && $live->format() === ExtraFormat::Composer && $live->latestVersion() !== '') {
                return $extra->withReleases($live->latestVersion(), $live->versions(), $live->requires());
            }
        }

        return $extra;
    }

    /** @return list<string> */
    public function tags(Coordinate $coordinate): array
    {
        foreach ($this->sources as $source) {
            $tags = $source instanceof TaggedSource ? $source->tagsOf($coordinate) : [];

            if ($tags !== []) {
                return $tags;
            }
        }

        return [];
    }

    /** @return list<Extra> */
    public function search(string $needle, ?ExtraFormat $format = null): array
    {
        $results = [];

        foreach ($this->all() as $extra) {
            if ($format !== null && $extra->format() !== $format) {
                continue;
            }

            if ($extra->matches($needle)) {
                $results[] = $extra;
            }
        }

        return $results;
    }

    /** @return array<string,string> */
    public function problems(): array
    {
        $problems = [];

        foreach ($this->sources as $source) {
            $reason = $source->unavailableReason();

            if ($reason !== null && $reason !== '') {
                $problems[$source->name()] = $reason;
            }
        }

        return $problems;
    }
}
