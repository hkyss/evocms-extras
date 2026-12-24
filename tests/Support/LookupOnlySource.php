<?php

namespace hkyss\Extras\Tests\Support;

use hkyss\Extras\Catalog\CatalogSource;
use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;

class LookupOnlySource implements CatalogSource
{
    /**
     * @param list<string>         $versions
     * @param array<string,string> $requires
     */
    public function __construct(
        private readonly string $latest = '',
        private readonly array $versions = [],
        private readonly array $requires = []
    ) {
    }

    public function name(): string
    {
        return 'Lookup';
    }

    public function all(): array
    {
        return [];
    }

    public function find(Coordinate $coordinate): ?Extra
    {
        return new Extra(
            $coordinate,
            ExtraFormat::Composer,
            latestVersion: $this->latest,
            versions: $this->versions,
            requires: $this->requires
        );
    }

    public function unavailableReason(): ?string
    {
        return null;
    }
}
