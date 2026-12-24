<?php

namespace hkyss\Extras\Tests\Unit\Manager;

use hkyss\Extras\Http\Middlewares\InstallerMiddleware;
use hkyss\Extras\Http\Middlewares\ManagerMiddleware;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class ManagerMiddlewareTest extends TestCase
{
    public function testAVisitorIsTurnedAwayBeforeTheHeaderIsAskedAbout(): void
    {
        $answer = $this->knock(false, 'POST', ['X-Requested-With' => 'XMLHttpRequest']);

        self::assertSame(401, $answer->getStatusCode());
        self::assertSame(
            ['success' => false, 'message' => 'Доступ только для администраторов.', 'errors' => []],
            json_decode((string) $answer->getContent(), true)
        );
    }

    public function testAManagerReadsWithoutTheHeader(): void
    {
        self::assertSame('passed through', $this->knock(true, 'GET')->getContent());
    }

    public function testAManagerWhoMayNotRunModulesIsRefused(): void
    {
        self::assertSame(403, $this->knock(true, 'GET', permissions: [])->getStatusCode());
    }

    public function testInstallingAsksForMoreThanRunningModules(): void
    {
        $request = Request::create('/api/v1/extras/admin/extras/vendor/package', 'POST');
        $next = static fn (): Response => new Response('passed through');

        self::assertSame(403, $this->installer(['exec_module'])->handle($request, $next)->getStatusCode());
        self::assertSame(
            'passed through',
            $this->installer(['exec_module', 'save_plugin'])->handle($request, $next)->getContent()
        );
    }

    public function testEveryRouteThatPlansOrWritesAsksForTheInstallerPermission(): void
    {
        $router = new Router(new Dispatcher());
        Route::swap($router);

        require dirname(__DIR__, 3) . '/src/Http/routes/api/v1.php';

        $guarded = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            self::assertContains(ManagerMiddleware::class, $route->gatherMiddleware());
            $guarded[$route->methods()[0] . ' ' . $route->uri()] = in_array(
                InstallerMiddleware::class,
                $route->gatherMiddleware(),
                true
            );
        }

        Route::clearResolvedInstances();

        self::assertSame([
            'GET api/v1/extras/admin/installed' => false,
            'GET api/v1/extras/admin/catalog' => false,
            'GET api/v1/extras/admin/extras/{vendor}/{package}/plan' => true,
            'POST api/v1/extras/admin/extras/{vendor}/{package}' => true,
            'DELETE api/v1/extras/admin/extras/{vendor}/{package}' => true,
        ], $guarded);
    }

    /** @dataProvider writes */
    public function testAWriteAnotherSiteSentIsRefused(string $method): void
    {
        $answer = $this->knock(true, $method);

        self::assertSame(403, $answer->getStatusCode());
        self::assertSame(
            ['success' => false, 'message' => 'Запрос отклонён: он пришёл не со страницы сайта.', 'errors' => []],
            json_decode((string) $answer->getContent(), true)
        );
    }

    /** @dataProvider writes */
    public function testAWriteTheModuleSentGoesThrough(string $method): void
    {
        self::assertSame(
            'passed through',
            $this->knock(true, $method, ['X-Requested-With' => 'XMLHttpRequest'])->getContent()
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writes(): array
    {
        return ['install' => ['POST'], 'remove' => ['DELETE']];
    }

    /**
     * @param array<string, string> $headers
     * @param list<string>          $permissions
     */
    private function knock(
        bool $signedIn,
        string $method,
        array $headers = [],
        array $permissions = ['exec_module']
    ): Response {
        $request = Request::create('/api/v1/extras/admin/extras/vendor/package', $method);

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        $guard = new class ($signedIn, $permissions) extends ManagerMiddleware {
            /** @param list<string> $permissions */
            public function __construct(private readonly bool $manager, private readonly array $permissions)
            {
            }

            protected function signedIn(): bool
            {
                return $this->manager;
            }

            protected function may(string $permission): bool
            {
                return in_array($permission, $this->permissions, true);
            }
        };

        return $guard->handle($request, static fn (): Response => new Response('passed through'));
    }

    /** @param list<string> $permissions */
    private function installer(array $permissions): InstallerMiddleware
    {
        return new class ($permissions) extends InstallerMiddleware {
            /** @param list<string> $permissions */
            public function __construct(private readonly array $permissions)
            {
            }

            protected function may(string $permission): bool
            {
                return in_array($permission, $this->permissions, true);
            }
        };
    }
}
