<?php

namespace App\Shared\Tenancy;

use Closure;

/**
 * Holds the organization (tenant) of the current request / job.
 *
 * Set by the ResolveOrganization middleware (Phase 1) for HTTP requests,
 * and by jobs via runAs() so background work is also tenant-safe.
 * Registered as a scoped singleton (fresh per request / per queued job).
 */
final class TenantContext
{
    private ?string $organizationId = null;

    public function set(?string $organizationId): void
    {
        $this->organizationId = $organizationId;
    }

    public function id(): ?string
    {
        return $this->organizationId;
    }

    public function has(): bool
    {
        return $this->organizationId !== null;
    }

    public function clear(): void
    {
        $this->organizationId = null;
    }

    /**
     * Run a callback inside a tenant, then restore the previous one.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(string $organizationId, Closure $callback): mixed
    {
        $previous = $this->organizationId;
        $this->organizationId = $organizationId;

        try {
            return $callback();
        } finally {
            $this->organizationId = $previous;
        }
    }
}
