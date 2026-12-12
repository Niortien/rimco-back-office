<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Routing\Router;
use App\Shared\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->group('/api/v1', ['GroupMiddleware'], static function (Router $api): void {
            $api->get('/medias/{id:' . Uuid::ROUTE . '}', [self::class, 'show'], ['RouteMiddleware']);
        });
        $this->router->post('/leads', [self::class, 'store']);
    }

    #[Test]
    public function itMatchesAParameterAndCombinesGroupMiddleware(): void
    {
        $id = Uuid::v7();
        $match = $this->router->match(new Request('GET', '/api/v1/medias/' . $id));

        self::assertSame(['id' => $id], $match->params);
        self::assertSame(['GroupMiddleware', 'RouteMiddleware'], $match->route->middleware);
    }

    #[Test]
    public function itRejectsAMalformedIdentifierWith404(): void
    {
        $this->expectExceptionObject(HttpException::notFound('Page introuvable.'));

        $this->router->match(new Request('GET', '/api/v1/medias/1 OR 1=1'));
    }

    #[Test]
    public function itAnswers405WithTheAllowedMethods(): void
    {
        try {
            $this->router->match(new Request('GET', '/leads'));
            self::fail('Une HttpException 405 était attendue.');
        } catch (HttpException $exception) {
            self::assertSame(405, $exception->status);
            self::assertSame('POST', $exception->headers['Allow']);
        }
    }
}
