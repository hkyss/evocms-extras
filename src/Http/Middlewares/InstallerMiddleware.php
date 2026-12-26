<?php

namespace hkyss\Extras\Http\Middlewares;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Installing an extra adds code to the site, so it asks for the permission that guards plugins. */
class InstallerMiddleware extends ManagerMiddleware
{
    public const PERMISSION = 'save_plugin';

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->may(self::PERMISSION)) {
            return $this->refuse('Недостаточно прав для установки и удаления дополнений.', 403);
        }

        return $next($request);
    }
}
