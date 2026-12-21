<?php
require_once __DIR__ . '/db.php';

final class TursoSessionHandler implements SessionHandlerInterface {
    private bool $ready = false;

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    private function initialize(): void {
        if ($this->ready) return;
        db()->exec('CREATE TABLE IF NOT EXISTS web_sessions (id TEXT PRIMARY KEY, data TEXT NOT NULL, expires_at INTEGER NOT NULL)');
        $this->ready = true;
    }

    public function read(string $id): string|false {
        $this->initialize();
        $st = db()->prepare('SELECT data FROM web_sessions WHERE id=? AND expires_at>?');
        $st->execute([$id, time()]);
        $data = $st->fetchColumn();
        return $data === false ? '' : (string)$data;
    }

    public function write(string $id, string $data): bool {
        $this->initialize();
        $st = db()->prepare('INSERT INTO web_sessions (id,data,expires_at) VALUES (?,?,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data, expires_at=excluded.expires_at');
        return $st->execute([$id, $data, time() + (int)ini_get('session.gc_maxlifetime')]);
    }

    public function destroy(string $id): bool {
        $this->initialize();
        return db()->prepare('DELETE FROM web_sessions WHERE id=?')->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false {
        $this->initialize();
        $st = db()->prepare('DELETE FROM web_sessions WHERE expires_at<?');
        $st->execute([time()]);
        return $st->rowCount();
    }
}

if (getenv('TURSO_DATABASE_URL')) {
    session_set_save_handler(new TursoSessionHandler(), true);
}
session_start();
