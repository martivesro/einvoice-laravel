<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Sapi;

use Illuminate\Contracts\Cache\Repository;
use Martive\EInvoice\Country\Sk\Sapi\AccessToken;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;

/**
 * Keeps SAPI-SK access tokens in a Laravel cache store, so that web
 * requests, queue workers and scheduled commands share one token instead of
 * each fetching its own.
 *
 * An access token is a credential: use a store only this application reads
 * (not a Redis or Memcached shared with other applications), and prefer one
 * that is not written to disk in plain text where others can read it.
 *
 * Each entry expires with its token. The keys come from the SAPI client,
 * which derives them from the token URL, client id and scope, never from
 * the client secret.
 */
final readonly class CacheTokenStore implements TokenStore
{
    public const DEFAULT_PREFIX = 'einvoice.sapi_token.';

    public function __construct(
        private Repository $cache,
        /** Prepended to every key, so tokens cannot collide with other entries of the store. */
        private string $prefix = self::DEFAULT_PREFIX,
    ) {}

    public function get(string $key): ?AccessToken
    {
        $value = $this->cache->get($this->prefix . $key);
        if (!\is_array($value) || !\is_string($value['value'] ?? null) || !\is_int($value['expires_at'] ?? null)) {
            // Missing, written by something else, or by an older version: fetch a new token.
            return null;
        }

        return new AccessToken($value['value'], (new \DateTimeImmutable())->setTimestamp($value['expires_at']));
    }

    public function save(string $key, AccessToken $token): void
    {
        // A plain array rather than the object: nothing to unserialize into
        // a class, and the format does not depend on the library version.
        // A token that has already expired is not stored (Laravel forgets
        // an entry whose expiry lies in the past).
        $this->cache->put(
            $this->prefix . $key,
            ['value' => $token->value, 'expires_at' => $token->expiresAt->getTimestamp()],
            $token->expiresAt,
        );
    }

    public function delete(string $key): void
    {
        $this->cache->forget($this->prefix . $key);
    }
}
