<?php

namespace hkyss\Extras\Domain;

final class Version
{
    private const NUMBERED = '~^v?\d+(\.\d+)*(-(?!dev)[A-Za-z0-9.]+)?$~i';

    public static function isNumbered(string $version): bool
    {
        return preg_match(self::NUMBERED, $version) === 1;
    }

    public static function isPrerelease(string $version): bool
    {
        return preg_match('~(^dev-|[-.](dev|alpha|beta|rc)[.\d]*$)~i', $version) === 1;
    }

    public static function isNewer(string $version, string $than): bool
    {
        return self::isNumbered($version)
            && self::isNumbered($than)
            && version_compare(ltrim($version, 'vV'), ltrim($than, 'vV'), '>');
    }

    public static function isRequested(string $version): bool
    {
        return !in_array(strtolower(trim($version)), ['', 'latest'], true);
    }
}
