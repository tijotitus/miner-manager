<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only  stratum+tcp://host:port  or  stratum+ssl://host:port
 *
 * - scheme must be exactly stratum+tcp or stratum+ssl (lower case)
 * - host must be a valid hostname, IPv4 or bracketed IPv6 address
 * - port is required and must be 1-65535
 * - no credentials, path, query string, fragment, whitespace or control characters
 */
class StratumUrl implements ValidationRule
{
    private const ALLOWED_SCHEMES = ['stratum+tcp', 'stratum+ssl'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '' || strlen($value) > 255) {
            $fail('The :attribute must be a valid stratum URL.');

            return;
        }

        if (preg_match('/[\s\x00-\x1F\x7F]/', $value)) {
            $fail('The :attribute must not contain whitespace or control characters.');

            return;
        }

        if (! preg_match('#^stratum\+(tcp|ssl)://#', $value)) {
            $fail('The :attribute must start with stratum+tcp:// or stratum+ssl://.');

            return;
        }

        $parts = parse_url($value);

        if ($parts === false
            || ! in_array($parts['scheme'] ?? null, self::ALLOWED_SCHEMES, true)
            || ! isset($parts['host'], $parts['port'])
        ) {
            $fail('The :attribute must look like stratum+tcp://host:port.');

            return;
        }

        $path = $parts['path'] ?? '';
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ($path !== '' && $path !== '/')) {
            $fail('The :attribute must only contain a host and port.');

            return;
        }

        if (! $this->isValidHost($parts['host'])) {
            $fail('The :attribute host is not a valid hostname or IP address.');

            return;
        }

        if ($parts['port'] < 1 || $parts['port'] > 65535) {
            $fail('The :attribute port must be between 1 and 65535.');
        }
    }

    private function isValidHost(string $host): bool
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return true;
        }

        // Hostname: labels of [a-z0-9-], not starting/ending with '-', at least one dot.
        return (bool) preg_match(
            '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
            $host
        );
    }
}
