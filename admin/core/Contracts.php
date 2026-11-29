<?php
declare(strict_types=1);

namespace NdtAdmin\Core\Contracts;

// ============================================================================
// ContentStoreInterface (Phases 2-4 Single Source of Truth)
// ============================================================================

/**
 * Contract for Phase 2-4 structured content storage (Single Source of Truth).
 * Phase 1 defines this interface so future modules plug in without core rewrites.
 */
interface ContentStoreInterface
{
    /**
     * Fetch all entities of a given type ('product', 'article', 'page_section', 'navigation').
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(string $entityType, ?string $lang = null): array;

    /**
     * Find a single entity by its stable slug/key.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $entityType, string $key, ?string $lang = null): ?array;

    /**
     * Create or update an entity payload inside a transaction.
     *
     * @param array<string, mixed> $payload
     */
    public function save(string $entityType, string $key, array $payload, int $actorUserId): bool;

    /**
     * Delete an entity by key.
     */
    public function delete(string $entityType, string $key, int $actorUserId): bool;
}

// ============================================================================
// GeneratorInterface (Unified Static Site Publisher)
// ============================================================================

/**
 * Contract for generating, validating, previewing, and atomically publishing
 * structured SSOT content across static HTML/JS/CSS/SEO outputs.
 */
interface GeneratorInterface
{
    /**
     * Compute pending file changes, diffs, and conflict status without writing to disk.
     *
     * @return array<string, mixed>
     */
    public function preview(?string $scope = null): array;

    /**
     * Validate and atomically publish static outputs via SafeWriter with snapshot rollback.
     *
     * @param array<string, string> $conflictChoices
     * @return array<string, mixed>
     */
    public function publish(?string $scope = null, int $actorUserId = 0, string $actorUsername = 'system', array $conflictChoices = []): array;

    /**
     * Roll back public site files to a previously recorded snapshot.
     *
     * @return array<string, mixed>
     */
    public function rollback(string $snapshotId, int $actorUserId = 0, string $actorUsername = 'system'): array;
}

