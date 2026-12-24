<?php

namespace hkyss\Extras\Catalog;

use hkyss\Extras\Domain\Coordinate;

/** A source that can name an extra's tags, which its listing leaves out as too costly. */
interface TaggedSource extends CatalogSource
{
    /** @return list<string> */
    public function tagsOf(Coordinate $coordinate): array;
}
