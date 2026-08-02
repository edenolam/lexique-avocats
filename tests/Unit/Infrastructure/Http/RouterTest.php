<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http;

use App\Presentation\Http\Request;
use App\Presentation\Http\Response;
use App\Presentation\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testItDispatchesAKnownRoute(): void
    {
        $router = new Router();
        $router->get('/health', static fn (Request $request): Response => Response::json(['status' => 'ok']));

        $response = $router->dispatch(new Request('GET', '/health'));

        self::assertSame(200, $response->status);
        self::assertSame('{"status":"ok"}', $response->body);
    }

    public function testItReturnsNotFoundForAnUnknownRoute(): void
    {
        $response = (new Router())->dispatch(new Request('GET', '/missing'));

        self::assertSame(404, $response->status);
    }

    public function testItAcceptsATrailingSlash(): void
    {
        $router = new Router();
        $router->get('/health', static fn (Request $request): Response => Response::json(['status' => 'ok']));

        $response = $router->dispatch(new Request('GET', '/health/'));

        self::assertSame(200, $response->status);
    }

    public function testItExtractsRouteParameters(): void
    {
        $router = new Router();
        $router->get('/lawyers/{id}', static fn (Request $request): Response => Response::json([
            'id' => $request->routeParameters['id'],
        ]));

        $response = $router->dispatch(new Request('GET', '/lawyers/42'));

        self::assertSame('{"id":"42"}', $response->body);
    }

    public function testHeadUsesTheGetRoute(): void
    {
        $router = new Router();
        $router->get('/health', static fn (Request $request): Response => Response::json(['status' => 'ok']));

        self::assertSame(200, $router->dispatch(new Request('HEAD', '/health'))->status);
    }
}
