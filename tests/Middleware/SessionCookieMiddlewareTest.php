<?php

declare(strict_types=1);

namespace Facile\OpenIDClientTest\Middleware;

use Facile\OpenIDClient\Middleware\SessionCookieMiddleware;
use Facile\OpenIDClientTest\TestCase;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Prophecy\Argument;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;

class SessionCookieMiddlewareTest extends TestCase
{
    /**
     * Regression test for the missing `Secure` flag on the session cookie.
     *
     * RFC 6265bis §4.1.2.5 (The Secure Attribute): when the Secure
     * attribute is present, the cookie is only sent over HTTPS. The session
     * cookie carries the id that maps, in the PSR-16 cache, to the auth
     * session holding `state`, `nonce` and `code_verifier`; without the
     * Secure flag it travels in cleartext on any non-TLS connection and can
     * be sniffed. The flag is set only when the request comes in over
     * https, so plain-http deployments keep working. The other flags
     * already set by the middleware (HttpOnly, Path=/, SameSite=Strict,
     * Max-Age) must keep being set.
     */
    public function testSessionCookieCarriesSecureFlag(): void
    {
        $cache = $this->prophesize(CacheInterface::class);
        $cache->get(Argument::type('string'))->willReturn(null);
        $cache->set(Argument::type('string'), Argument::type('string'), Argument::type('int'))->willReturn(true);

        $handler = $this->prophesize(RequestHandlerInterface::class);
        $handler->handle(Argument::type(ServerRequestInterface::class))->willReturn(new Response(200));

        $middleware = new SessionCookieMiddleware($cache->reveal());

        $request = new ServerRequest('GET', 'https://app.example.com/callback');

        $response = $middleware->process($request, $handler->reveal());

        $setCookie = $response->getHeaderLine('Set-Cookie');

        self::assertNotSame('', $setCookie);
        self::assertStringContainsString('Secure', $setCookie);
        self::assertStringContainsString('HttpOnly', $setCookie);
        self::assertStringContainsString('SameSite=Strict', $setCookie);
        self::assertStringContainsString('Path=/', $setCookie);
    }

    /**
     * The `Secure` flag is conditional on the request scheme: on plain-http
     * requests the cookie must NOT carry it, otherwise the browser would
     * never send it back and the session would be lost on every request.
     */
    public function testSessionCookieOmitsSecureFlagOnHttp(): void
    {
        $cache = $this->prophesize(CacheInterface::class);
        $cache->get(Argument::type('string'))->willReturn(null);
        $cache->set(Argument::type('string'), Argument::type('string'), Argument::type('int'))->willReturn(true);

        $handler = $this->prophesize(RequestHandlerInterface::class);
        $handler->handle(Argument::type(ServerRequestInterface::class))->willReturn(new Response(200));

        $middleware = new SessionCookieMiddleware($cache->reveal());

        $request = new ServerRequest('GET', 'http://app.example.test/callback');

        $response = $middleware->process($request, $handler->reveal());

        $setCookie = $response->getHeaderLine('Set-Cookie');

        self::assertNotSame('', $setCookie);
        self::assertStringNotContainsString('Secure', $setCookie);
        self::assertStringContainsString('HttpOnly', $setCookie);
        self::assertStringContainsString('SameSite=Strict', $setCookie);
    }

    /**
     * Guard test: an existing session cookie id is reused (not replaced) and
     * the session data is written back under the same cache key.
     */
    public function testExistingSessionCookieIdIsReused(): void
    {
        $cache = $this->prophesize(CacheInterface::class);
        $cache->get('existing-session-id')->willReturn('{"state":"s","nonce":"n"}');
        $cache->set('existing-session-id', Argument::type('string'), Argument::type('int'))->willReturn(true);

        $handler = $this->prophesize(RequestHandlerInterface::class);
        $handler->handle(Argument::type(ServerRequestInterface::class))->willReturn(new Response(200));

        $middleware = new SessionCookieMiddleware($cache->reveal());

        $request = new ServerRequest('GET', 'https://app.example.com/callback', ['Cookie' => 'openid=existing-session-id']);

        $response = $middleware->process($request, $handler->reveal());

        self::assertStringContainsString('openid=existing-session-id', $response->getHeaderLine('Set-Cookie'));
    }
}
