<?php
/**
 * RideSync - Database Target Switcher
 * 
 * Allows switching local RideSync between:
 * 1. 'local'  -> Local XAMPP MySQL (localhost:3306 / ridesync_db)
 * 2. 'cloud'  -> Deployed Cloud MySQL (uses --host / --port / --db / --user or env)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$envFile = realpath(__DIR__ . '/../.env');
if (!$envFile || !file_exists($envFile)) {
    $envFile = __DIR__ . '/../.env';
}

$mode = strtolower($argv[1] ?? '');

if (!in_array($mode, ['local', 'cloud', 'status'], true)) {
    echo "Usage:\n";
    echo "  php tools/switch_db_target.php local                  # Connect to local XAMPP MySQL\n";
    echo "  php tools/switch_db_target.php cloud <host> <port> <db> <user> <password>  # Connect to cloud MySQL\n";
    echo "  php tools/switch_db_target.php status                 # Display current target\n";
    exit(1);
}

$content = file_exists($envFile) ? file_get_contents($envFile) : '';

function get_env_val(string $content, string $key, string $default = ''): string {
    if (preg_match('/^' . preg_quote($key, '/') . '=(.*)$/m', $content, $m)) {
        return trim($m[1], " \t\n\r\0\x0B\"'");
    }
    return $default;
}

function set_env_val(string &$content, string $key, string $val): void {
    if (preg_match('/^' . preg_quote($key, '/') . '=.*$/m', $content)) {
        $content = preg_replace('/^' . preg_quote($key, '/') . '=.*$/m', "{$key}={$val}", $content);
    } else {
        $content .= "\n{$key}={$val}";
    }
}

if ($mode === 'status') {
    $host = get_env_val($content, 'RIDESYNC_DB_HOST', 'localhost');
    $user = get_env_val($content, 'RIDESYNC_DB_USER', 'root');
    $db   = get_env_val($content, 'RIDESYNC_DB_NAME', 'ridesync_db');
    $port = get_env_val($content, 'RIDESYNC_DB_PORT', '3306');

    echo "========================================================\n";
    echo "   RideSync Database Target Status                      \n";
    echo "========================================================\n";
    $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    echo "Target Mode : " . ($isLocal ? "LOCAL (XAMPP MySQL)" : "CLOUD (Live Deployed DB)") . "\n";
    echo "Host        : {$host}:{$port}\n";
    echo "Database    : {$db}\n";
    echo "Username    : {$user}\n";
    echo "========================================================\n";
    exit(0);
}

if ($mode === 'local') {
    set_env_val($content, 'RIDESYNC_DB_HOST', 'localhost');
    set_env_val($content, 'RIDESYNC_DB_PORT', '3306');
    set_env_val($content, 'RIDESYNC_DB_NAME', 'ridesync_db');
    set_env_val($content, 'RIDESYNC_DB_USER', 'root');
    set_env_val($content, 'RIDESYNC_DB_PASSWORD', '');
    file_put_contents($envFile, $content);

    echo "[OK] Switched RideSync to LOCAL database (localhost:3306 / ridesync_db).\n";
    exit(0);
}

if ($mode === 'cloud') {
    $host = $argv[2] ?? '';
    $port = $argv[3] ?? '4000';
    $db   = $argv[4] ?? 'ridesync_db';
    $user = $argv[5] ?? '';
    $pass = $argv[6] ?? '';

    if ($host === '' || $user === '' || $pass === '') {
        fwrite(STDERR, "[ERROR] Usage: php tools/switch_db_target.php cloud <host> <port> <db> <user> <password>\n");
        exit(1);
    }

    set_env_val($content, 'RIDESYNC_DB_HOST', $host);
    set_env_val($content, 'RIDESYNC_DB_PORT', $port);
    set_env_val($content, 'RIDESYNC_DB_NAME', $db);
    set_env_val($content, 'RIDESYNC_DB_USER', $user);
    set_env_val($content, 'RIDESYNC_DB_PASSWORD', $pass);
    file_put_contents($envFile, $content);

    echo "[OK] Switched RideSync to CLOUD database ({$host}:{$port} / {$db}).\n";
    echo "Local RideSync will now read and write directly to the live deployed database!\n";
    exit(0);
}
