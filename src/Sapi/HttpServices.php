<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Sapi;

use Illuminate\Contracts\Container\Container;
use Martive\EInvoiceLaravel\ConfigurationException;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Finds the PSR-18 client, PSR-17 factories and PSR-20 clock the SAPI-SK
 * client and the Peppol lookup need, in this order:
 *
 * 1. the binding named in the configuration ("http_client", "request_factory",
 *    "stream_factory", "clock");
 * 2. the binding of the interface, when the application or a package bound it;
 * 3. Guzzle, which laravel/framework requires: GuzzleHttp\Client as the
 *    client (it implements PSR-18), GuzzleHttp\Psr7\HttpFactory as the
 *    factories; for the factories, also the client itself when it is one.
 *    The clock falls back to the library's system clock.
 *
 * When nothing usable is found it throws a ConfigurationException naming
 * what to install or bind. Resolving happens when a SAPI-SK client or the
 * factory is first used, so an application that uses neither needs no HTTP
 * client at all.
 *
 * @internal
 */
final readonly class HttpServices
{
    private const GUZZLE_CLIENT = 'GuzzleHttp\\Client';

    private const GUZZLE_FACTORY = 'GuzzleHttp\\Psr7\\HttpFactory';

    /** A SAPI call that hangs must not hold a worker forever. */
    public const GUZZLE_OPTIONS = ['timeout' => 30, 'connect_timeout' => 10];

    private const INSTALL_HINT = 'Install Guzzle ("composer require guzzlehttp/guzzle", laravel/framework already requires it), bind %s in the container, or set "%s.%s" to the name of a binding that implements it.';

    public function __construct(
        public ClientInterface $httpClient,
        public RequestFactoryInterface $requestFactory,
        public StreamFactoryInterface $streamFactory,
        public ?ClockInterface $clock,
    ) {}

    /**
     * @param array<string, string|null> $bindings binding names by key ("http_client", ...); null for the default
     * @param string                     $path     the configuration path of the bindings, for messages
     * @param string                     $guzzleClient  overridable for tests only
     * @param string                     $guzzleFactory overridable for tests only
     * @param array<string, mixed>       $guzzleOptions the options of a Guzzle client created here
     */
    public static function resolve(
        Container $container,
        array $bindings,
        string $path,
        string $guzzleClient = self::GUZZLE_CLIENT,
        string $guzzleFactory = self::GUZZLE_FACTORY,
        array $guzzleOptions = self::GUZZLE_OPTIONS,
    ): self {
        $httpClient = self::service($container, $bindings['http_client'] ?? null, ClientInterface::class, $path, 'http_client')
            ?? self::guzzle($guzzleClient, ClientInterface::class, [$guzzleOptions])
            ?? throw new ConfigurationException(\sprintf('No PSR-18 HTTP client is available. ' . self::INSTALL_HINT, ClientInterface::class, $path, 'http_client'));

        $requestFactory = self::service($container, $bindings['request_factory'] ?? null, RequestFactoryInterface::class, $path, 'request_factory')
            ?? ($httpClient instanceof RequestFactoryInterface ? $httpClient : null)
            ?? self::guzzle($guzzleFactory, RequestFactoryInterface::class)
            ?? throw new ConfigurationException(\sprintf('No PSR-17 request factory is available. ' . self::INSTALL_HINT, RequestFactoryInterface::class, $path, 'request_factory'));

        $streamFactory = self::service($container, $bindings['stream_factory'] ?? null, StreamFactoryInterface::class, $path, 'stream_factory')
            ?? ($httpClient instanceof StreamFactoryInterface ? $httpClient : null)
            ?? self::guzzle($guzzleFactory, StreamFactoryInterface::class)
            ?? throw new ConfigurationException(\sprintf('No PSR-17 stream factory is available. ' . self::INSTALL_HINT, StreamFactoryInterface::class, $path, 'stream_factory'));

        $clock = self::service($container, $bindings['clock'] ?? null, ClockInterface::class, $path, 'clock');

        return new self($httpClient, $requestFactory, $streamFactory, $clock);
    }

    /**
     * The configured binding, else the interface's binding, else null.
     *
     * @template T of object
     *
     * @param class-string<T> $interface
     *
     * @return T|null
     */
    private static function service(Container $container, ?string $binding, string $interface, string $path, string $key): ?object
    {
        if ($binding === null) {
            if (!$container->bound($interface)) {
                return null;
            }
            $binding = $interface;
        }
        $service = $container->make($binding);
        if (!$service instanceof $interface) {
            throw new ConfigurationException(\sprintf(
                'The binding "%s" (option "%s.%s") must implement %s, %s given.',
                $binding,
                $path,
                $key,
                $interface,
                \get_debug_type($service),
            ));
        }

        return $service;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>  $interface
     * @param list<mixed>      $arguments
     *
     * @return T|null
     */
    private static function guzzle(string $class, string $interface, array $arguments = []): ?object
    {
        if (!\class_exists($class) || !\is_a($class, $interface, true)) {
            return null;
        }
        $service = new $class(...$arguments);

        return $service instanceof $interface ? $service : null;
    }
}
