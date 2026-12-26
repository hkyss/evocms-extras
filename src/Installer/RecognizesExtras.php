<?php

namespace hkyss\Extras\Installer;

/** An installer whose records also hold things that are not extras. */
interface RecognizesExtras
{
    public function recognizes(string $coordinate): bool;
}
