<?php
declare(strict_types=1);

// ---------------------------------------------------------------------------
// PHP sessions stored in the database (table web_sessions) instead of files,
// because free web hosts wipe their disk on every restart. Every step is a
// stored procedure: the web account still has no table access.
// sp_session_read also takes a lock on the session until close(), so two
// requests from the same browser cannot overwrite each other's changes.
// ---------------------------------------------------------------------------

final class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private const LIFETIME = 7200;   // seconds; matches the 2-hour idle timeout in bootstrap.php
    private ?string $locked = null;

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $this->locked = $id;
        return (string) db_call('sp_session_read', [$id], ['data'])['out']['data'];
    }

    public function write(string $id, string $data): bool
    {
        db_call('sp_session_write', [$id, $data, self::LIFETIME]);
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        db_call('sp_session_touch', [$id, self::LIFETIME]);
        return true;
    }

    public function validateId(string $id): bool
    {
        // Strict mode: only ids of existing sessions are accepted. (This takes
        // the session lock a second time; locks are counted, and all of them
        // end when the request's database connection closes.)
        return db_call('sp_session_read', [$id], ['data'])['out']['data'] !== '';
    }

    public function destroy(string $id): bool
    {
        db_call('sp_session_destroy', [$id]);
        return true;
    }

    public function close(): bool
    {
        if ($this->locked !== null) {
            db_call('sp_session_release', [$this->locked]);
            $this->locked = null;
        }
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return (int) db_call('sp_session_gc', [], ['deleted'])['out']['deleted'];
    }
}
