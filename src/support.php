<?php
declare(strict_types=1);

function uuid4(): string
{
    $b = random_bytes(16);
    $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
    $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function iso_now(): string
{
    return gmdate('Y-m-d\TH:i:s.000\Z');
}

/** Cryptographically random float in [0,1), used for every loot and combat roll. */
function secure_random(): float
{
    return random_int(0, 4294967295) / 4294967296;
}

function env(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false || $value === '' ? $default : $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('DB_HOST', 'db'), env('DB_PORT', '3306'), env('DB_NAME', 'ironclad')),
            env('DB_USER', 'ironclad'),
            env('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $pdo->exec("SET time_zone='+00:00'");
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }
    return $pdo;
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

/** JSON encode, keeping empty maps as {} so the browser code sees objects, not arrays. */
function to_json(mixed $value): string
{
    $maps = ['equipped', 'gear', 'missions', 'completed', 'forging', 'resistances', 'damageReduction'];
    $walk = function (mixed $v, string|int $key = '') use (&$walk, $maps) {
        if (!is_array($v)) {
            return $v;
        }
        if ($v === [] && in_array($key, $maps, true)) {
            return new stdClass();
        }
        foreach ($v as $k => $child) {
            $v[$k] = $walk($child, $k);
        }
        return $v;
    };
    return json_encode($walk($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function from_json(string $json): array
{
    return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
}

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

class ApiError extends RuntimeException
{
    public function __construct(string $message, public int $status = 400, public array $extra = [])
    {
        parent::__construct($message);
    }
}

function now_ms(): int
{
    return (int) floor(microtime(true) * 1000);
}
