<?php
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0775, true);
        $pdo = new PDO('sqlite:' . __DIR__ . '/data/choir.db');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE IF NOT EXISTS applicants (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            submission_id TEXT UNIQUE,
            name TEXT, phone TEXT, voice TEXT, raw TEXT,
            status TEXT DEFAULT 'pending',
            checkout_id TEXT, receipt TEXT, amount REAL,
            last_push INTEGER DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            paid_at TEXT
        )");
        $have = array_column($pdo->query('PRAGMA table_info(applicants)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach (['signature','elder_name','elder_date','director_name','director_date'] as $c)
            if (!in_array($c, $have)) $pdo->exec("ALTER TABLE applicants ADD COLUMN $c TEXT");
        $pdo->exec("CREATE TABLE IF NOT EXISTS choir_rules (id INTEGER PRIMARY KEY CHECK (id=1), content TEXT NOT NULL)");
        $defaultRules = "1. Time Keeping\nEach choir member is required to attend all choir practices and meetings at the right time.\n\nLateness: members are expected to arrive on time for all practices and meetings.\nAbsentism: repeated absences may require a meeting with the disciplinary committee for guidance and resolution.\nMeetings: Sundays 4:00 PM - 6:00 PM; Thursday 6:00 PM - 8:00 PM (on certain occasions).\n\n2. Choir Uniform\nAll church choir members are required to be modest in dressing and appearance.\nYear 2025 uniforms:\nLadies: Parliament Blue skirt and baby pink blouse; Navy blue dress (yellow or purple belt and flower); Hot pink dress and blue shoes; White T-shirt; Hot pink dress; Green dress; Grey dress; Black skirt and white blouse; Mustard yellow.\nMen: Navy blue suit (white shirt and yellow tie, or light purple shirt and striped purple tie); Navy blue suit with white shirt and yellow tie; White T-shirt; Parliament Blue suit with grey shirt and pink tie; Grey trousers; Navy blue trousers; Black trouser and white shirt; Green suit.\nAll choir members are encouraged to have all uniforms.\n\n3. Order in the Church\nOrder and respect are to be always maintained during choir practices.\nAll choir members should sit at the designated sitting position in the church.";
        $st = $pdo->prepare('INSERT OR IGNORE INTO choir_rules (id, content) VALUES (1, ?)');
        $st->execute([$defaultRules]);
    }
    return $pdo;
}
