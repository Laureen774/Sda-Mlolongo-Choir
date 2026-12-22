<?php

/** Minimal Turso/libSQL HTTP client with the subset of PDO used by this app. */
final class TursoDatabase {
    private string $endpoint;
    private string $token;
    private string $lastInsertId = '0';

    public function __construct(string $url, string $token) {
        $url = preg_replace('/^libsql:/i', 'https:', trim($url));
        if (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with($url, 'https://')) {
            throw new RuntimeException('TURSO_DATABASE_URL must be a valid libsql:// or https:// URL.');
        }
        $this->endpoint = rtrim($url, '/') . '/v2/pipeline';
        $this->token = $token;
    }

    public function prepare(string $sql): TursoStatement { return new TursoStatement($this, $sql); }

    public function query(string $sql): TursoStatement {
        $statement = $this->prepare($sql);
        $statement->execute();
        return $statement;
    }

    public function exec(string $sql): int {
        $statement = $this->query($sql);
        return $statement->rowCount();
    }

    public function lastInsertId(): string { return $this->lastInsertId; }

    /** @return array{rows: array<int, array<string, mixed>>, affected: int} */
    public function execute(string $sql, array $params = []): array {
        $stmt = ['sql' => $sql];
        if ($params) {
            $stmt['args'] = array_map([$this, 'encodeValue'], array_values($params));
        }
        $payload = [
            'baton' => null,
            'requests' => [
                ['type' => 'execute', 'stmt' => $stmt],
                ['type' => 'close'],
            ],
        ];
        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->token,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($body === false || $httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException('Turso request failed' . ($curlError ? ': ' . $curlError : " (HTTP $httpCode)"));
        }
        $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $result = $response['results'][0] ?? null;
        if (($result['type'] ?? '') === 'error') {
            throw new RuntimeException('Turso SQL error: ' . ($result['error']['message'] ?? 'unknown error'));
        }
        $data = $result['response']['result'] ?? [];
        $columns = array_column($data['cols'] ?? [], 'name');
        $rows = [];
        foreach (($data['rows'] ?? []) as $row) {
            $record = [];
            foreach ($columns as $index => $name) {
                $record[$name] = $this->decodeValue($row[$index] ?? null);
            }
            $rows[] = $record;
        }
        $this->lastInsertId = (string)($data['last_insert_rowid'] ?? $this->lastInsertId);
        return ['rows' => $rows, 'affected' => (int)($data['affected_row_count'] ?? 0)];
    }

    private function encodeValue(mixed $value): array {
        if ($value === null) return ['type' => 'null'];
        if (is_bool($value)) return ['type' => 'integer', 'value' => $value ? '1' : '0'];
        if (is_int($value)) return ['type' => 'integer', 'value' => (string)$value];
        if (is_float($value)) return ['type' => 'float', 'value' => $value];
        return ['type' => 'text', 'value' => (string)$value];
    }

    private function decodeValue(?array $value): mixed {
        if ($value === null || ($value['type'] ?? '') === 'null') return null;
        return match ($value['type'] ?? '') {
            'integer' => (int)$value['value'],
            'float' => (float)$value['value'],
            'text' => (string)$value['value'],
            'blob' => base64_decode((string)$value['base64'], true) ?: '',
            default => null,
        };
    }
}

final class TursoStatement {
    private array $rows = [];
    private int $cursor = 0;
    private int $affected = 0;

    public function __construct(private TursoDatabase $db, private string $sql) {}

    public function execute(?array $params = null): bool {
        $result = $this->db->execute($this->sql, $params ?? []);
        $this->rows = $result['rows'];
        $this->affected = $result['affected'];
        $this->cursor = 0;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_ASSOC): array|false {
        if (!isset($this->rows[$this->cursor])) return false;
        return $this->rows[$this->cursor++];
    }

    public function fetchAll(int $mode = PDO::FETCH_ASSOC): array {
        $rows = array_slice($this->rows, $this->cursor);
        $this->cursor = count($this->rows);
        return $rows;
    }

    public function fetchColumn(int $column = 0): mixed {
        $row = $this->fetch();
        if ($row === false) return false;
        $values = array_values($row);
        return $values[$column] ?? false;
    }

    public function rowCount(): int { return $this->affected; }
}

function db(): object {
    static $connection;
    if ($connection) return $connection;

    $cfg = require __DIR__ . '/config.php';
    $mysql = $cfg['mysql'];
    if ($mysql['host'] !== '' && $mysql['database'] !== '') {
        $dsn = 'mysql:host=' . $mysql['host'] . ';port=' . $mysql['port'] . ';dbname=' . $mysql['database'] . ';charset=utf8mb4';
        $connection = new PDO($dsn, $mysql['username'], $mysql['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $connection->exec("CREATE TABLE IF NOT EXISTS applicants (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, submission_id VARCHAR(64) UNIQUE,
            name VARCHAR(255), phone VARCHAR(32), voice VARCHAR(32), raw LONGTEXT,
            status VARCHAR(32) DEFAULT 'pending', checkout_id VARCHAR(128), receipt VARCHAR(128), amount DECIMAL(10,2),
            last_push BIGINT DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, paid_at DATETIME,
            signature LONGTEXT, elder_name VARCHAR(255), elder_date VARCHAR(64), director_name VARCHAR(255), director_date VARCHAR(64)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $connection->exec("CREATE TABLE IF NOT EXISTS choir_rules (id INT PRIMARY KEY, content LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $connection->exec("CREATE TABLE IF NOT EXISTS web_sessions (id VARCHAR(128) PRIMARY KEY, data LONGTEXT NOT NULL, expires_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $connection->exec("CREATE TABLE IF NOT EXISTS admin_settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $defaultRules = "1. TIME KEEPING\nEach choir member is required to attend all choir practices and meetings at the right time.\nâœ“ LATENESS - Members are expected to arrive on time for all practices and meetings.\nâœ“ ABSENTISM - Repeated absences may require a meeting with the disciplinary committee for guidance and resolution.\nâœ“ MEETINGS:\nSUNDAYS - 4:00 PM - 6:00 PM\nTHURSDAY - 6:00 PM - 8:00 PM (On Certain Occasions)\n\n2. CHOIR UNIFORM\nAll church choir members are required to be modest in dressing and appearance.\nMLOLONGO CENTRAL CHURCH UNIFORMS - YEAR 2025\nLadies: Parliament Blue Skirt and baby pink blouse; Navy blue dress (yellow belt & yellow flower, purple belt & purple flower); Hot pink dress and blue shoes; White T-shirt; Hot Pink Dress; Green Dress; Grey dress; Black skirt and white blouse; Mustard Yellow.\nMen: Navy blue suit (white shirt & yellow tie, light purple shirt & striped purple tie); Navy Blue suit: white shirt yellow tie; White T-shirt; Parliament Blue suit + Grey shirt + Pink tie; Grey Trousers; Navy Blue trousers; Black trouser & white shirt; Green suit.\nNote: ALL THE CHOIR MEMBERS ARE ENCOURAGED TO HAVE ALL UNIFORMS.\n\n3. ORDER IN THE CHURCH:\nâ€¢ Order and respect are to be always maintained during choir practices.\nâ€¢ All choir members should sit at the designated sitting position in the church.";
        $st = $connection->prepare('INSERT IGNORE INTO choir_rules (id, content) VALUES (1, ?)');
        $st->execute([$defaultRules]);
        return $connection;
    }
    $tursoUrl = getenv('TURSO_DATABASE_URL');
    $tursoToken = getenv('TURSO_AUTH_TOKEN');
    if ($tursoUrl !== false && $tursoUrl !== '') {
        if ($tursoToken === false || $tursoToken === '') {
            throw new RuntimeException('Set TURSO_AUTH_TOKEN alongside TURSO_DATABASE_URL.');
        }
        $connection = new TursoDatabase($tursoUrl, $tursoToken);
    } else {
        if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0775, true);
        $connection = new PDO('sqlite:' . __DIR__ . '/data/choir.db');
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    $connection->exec("CREATE TABLE IF NOT EXISTS applicants (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        submission_id TEXT UNIQUE,
        name TEXT, phone TEXT, voice TEXT, raw TEXT,
        status TEXT DEFAULT 'pending',
        checkout_id TEXT, receipt TEXT, amount REAL,
        last_push INTEGER DEFAULT 0,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        paid_at TEXT,
        signature TEXT, elder_name TEXT, elder_date TEXT,
        director_name TEXT, director_date TEXT
    )");
    $knownColumns = array_column($connection->query('PRAGMA table_info(applicants)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    foreach (['signature', 'elder_name', 'elder_date', 'director_name', 'director_date'] as $column) {
        if (!in_array($column, $knownColumns, true)) {
            $connection->exec("ALTER TABLE applicants ADD COLUMN $column TEXT");
        }
    }
    $connection->exec('CREATE TABLE IF NOT EXISTS choir_rules (id INTEGER PRIMARY KEY CHECK (id=1), content TEXT NOT NULL)');
    $connection->exec('CREATE TABLE IF NOT EXISTS admin_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');
    $defaultRules = "1. TIME KEEPING\nEach choir member is required to attend all choir practices and meetings at the right time.\n✓ LATENESS - Members are expected to arrive on time for all practices and meetings.\n✓ ABSENTISM - Repeated absences may require a meeting with the disciplinary committee for guidance and resolution.\n✓ MEETINGS:\nSUNDAYS - 4:00 PM - 6:00 PM\nTHURSDAY - 6:00 PM - 8:00 PM (On Certain Occasions)\n\n2. CHOIR UNIFORM\nAll church choir members are required to be modest in dressing and appearance.\nMLOLONGO CENTRAL CHURCH UNIFORMS - YEAR 2025\nLadies: Parliament Blue Skirt and baby pink blouse; Navy blue dress (yellow belt & yellow flower, purple belt & purple flower); Hot pink dress and blue shoes; White T-shirt; Hot Pink Dress; Green Dress; Grey dress; Black skirt and white blouse; Mustard Yellow.\nMen: Navy blue suit (white shirt & yellow tie, light purple shirt & striped purple tie); Navy Blue suit: white shirt yellow tie; White T-shirt; Parliament Blue suit + Grey shirt + Pink tie; Grey Trousers; Navy Blue trousers; Black trouser & white shirt; Green suit.\nNote: ALL THE CHOIR MEMBERS ARE ENCOURAGED TO HAVE ALL UNIFORMS.\n\n3. ORDER IN THE CHURCH:\n• Order and respect are to be always maintained during choir practices.\n• All choir members should sit at the designated sitting position in the church.";
    $st = $connection->prepare('INSERT OR IGNORE INTO choir_rules (id, content) VALUES (1, ?)');
    $st->execute([$defaultRules]);
    $st = $connection->query('SELECT content FROM choir_rules WHERE id=1');
    $savedRules = (string)$st->fetchColumn();
    if (str_contains($savedRules, 'Ladies: Parliament Blue skirt and baby pink blouse; Navy blue dress (yellow or purple belt and flower)')) {
        $connection->prepare('UPDATE choir_rules SET content=? WHERE id=1')->execute([$defaultRules]);
    }
    return $connection;
}
