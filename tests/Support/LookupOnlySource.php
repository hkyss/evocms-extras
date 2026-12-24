<?php

namespace hkyss\Extras\Tests\Support;

use hkyss\Extras\Catalog\CatalogSource;
use hkyss\Extras\Domain\Coordinate;
use hkyss\Extras\Domain\Extra;
use hkyss\Extras\Domain\ExtraFormat;

class LookupOnlySource implements CatalogSource
{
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
        return new Extra($coordinate, ExtraFormat::Composer);
    }

    public function unavailableReason(): ?string
    {
        return null;
    }
}
