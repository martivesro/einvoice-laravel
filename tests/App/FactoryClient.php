<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\App;

use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

/** A PSR-18 client that is its own PSR-17 factory, as Symfony's Psr18Client is. Never sends anything. */
final class FactoryClient implements ClientInterface, RequestFactoryInterface, StreamFactoryInterface
{
    private HttpFactory $factory;

    public function __construct()
    {
        $this->factory = new HttpFactory();
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        throw new \LogicException('No request may be sent in a test.');
    }

    public function createRequest(string $method, $uri): RequestInterface
    {
        return $this->factory->createRequest($method, $uri);
    }

    public function createStream(string $content = ''): StreamInterface
    {
        return $this->factory->createStream($content);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        return $this->factory->createStreamFromFile($filename, $mode);
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        return $this->factory->createStreamFromResource($resource);
    }
}
