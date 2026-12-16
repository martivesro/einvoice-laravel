<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Sapi;

use GuzzleHttp\Psr7\Response;
use Martive\EInvoiceLaravel\Tests\App\FakeHttpClient;
use Martive\EInvoiceLaravel\Tests\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Binds a recording fake PSR-18 client, and helps assert the exact requests
 * the SAPI-SK client sends. No test sends a real HTTP request. All
 * credentials, tokens and participants are invented.
 */
abstract class SapiTestCase extends TestCase
{
    protected const TOKEN = 'eyJ.invented-token.sig';

    /** Binds a fake as the PSR-18 client; the PSR-17 factories fall back to Guzzle's. */
    protected function fakeHttp(string $binding = ClientInterface::class): FakeHttpClient
    {
        $http = new FakeHttpClient();
        $this->app?->instance($binding, $http);

        return $http;
    }

    /** @return array<string, string> */
    protected static function defaultClient(): array
    {
        return [
            'base_url' => 'https://ap.example/sapi',
            'client_id' => 'erp-default',
            'client_secret' => 'invented-default-secret-5d1c',
            'participant_id' => '0245:2021234567',
        ];
    }

    protected static function token(string $value = self::TOKEN, int $expiresIn = 900): ResponseInterface
    {
        return self::jsonResponse(['access_token' => $value, 'token_type' => 'Bearer', 'expires_in' => $expiresIn]);
    }

    protected static function emptyList(): ResponseInterface
    {
        return self::jsonResponse(['documents' => []]);
    }

    /** @param array<string, mixed> $body */
    protected static function jsonResponse(array $body): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string) \json_encode($body));
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    protected static function assertTokenRequest(RequestInterface $request, string $url, array $fields, array $headers = []): void
    {
        self::assertSame('POST', $request->getMethod());
        self::assertSame($url, (string) $request->getUri());
        self::assertFalse($request->hasHeader('Authorization'));
        self::assertSame($fields, \json_decode((string) $request->getBody(), true, 8, \JSON_THROW_ON_ERROR));
        foreach ($headers as $name => $value) {
            self::assertSame($value, $request->getHeaderLine($name));
        }
    }

    /** @param array<string, string> $headers */
    protected static function assertListRequest(RequestInterface $request, string $url, string $participant, array $headers = []): void
    {
        self::assertSame('GET', $request->getMethod());
        self::assertSame($url, (string) $request->getUri());
        self::assertSame('Bearer ' . self::TOKEN, $request->getHeaderLine('Authorization'));
        self::assertSame($participant, $request->getHeaderLine('X-Peppol-Participant-Id'));
        foreach ($headers as $name => $value) {
            self::assertSame($value, $request->getHeaderLine($name));
        }
    }
}
