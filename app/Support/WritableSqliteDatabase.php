<?php

namespace App\Support;

/**
 * Keeps a file-based SQLite database writable when the application is served from a read-only
 * filesystem, as on Vercel, where only the temporary directory can be written.
 *
 * The bundled database is copied to the temporary directory on first use, and the copy is used from
 * then on. Changes made to the copy last only as long as the server instance that made them.
 */
final class WritableSqliteDatabase
{
    public function __construct(private readonly string $temporaryDirectory) {}

    /**
     * The database to connect to: the configured file when it and its directory can be written (SQLite
     * also writes a journal file next to it), otherwise the writable copy. In-memory databases, missing
     * files and copies that cannot be made keep the configured path.
     */
    public function path(string $configuredPath, string $basePath): string
    {
        if ($configuredPath === ':memory:' || str_contains($configuredPath, 'mode=memory') || str_starts_with($configuredPath, 'file:')) {
            return $configuredPath;
        }

        $database = realpath($configuredPath) ?: realpath($basePath.DIRECTORY_SEPARATOR.$configuredPath);

        if ($database === false || (is_writable($database) && is_writable(dirname($database)))) {
            return $configuredPath;
        }

        $copy = rtrim($this->temporaryDirectory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.basename($database);

        if (file_exists($copy)) {
            return $copy;
        }

        // The copy is made under a unique name and then linked into place, which fails if another request
        // got there first, so no request ever opens a partial copy or replaces one that is already in use.
        $partial = $copy.'.'.bin2hex(random_bytes(6)).'.partial';
        $copied = @copy($database, $partial) && (@link($partial, $copy) || file_exists($copy));
        @unlink($partial);

        return $copied ? $copy : $configuredPath;
    }
}
