<?php
declare(strict_types=1);

const WORLD_RULES = [
    'seasonal' => ['id' => 'vanguard', 'number' => '01', 'name' => 'Seasonal', 'motto' => 'The eight-month front line.', 'months' => 8, 'rate' => 1.0, 'description' => 'Seasonal world · eight months · standard 1× XP and credits. A fresh world begins when the round ends.'],
    'blitz' => ['id' => 'forge', 'number' => '02', 'name' => 'Blitz', 'motto' => 'Move fast. Build faster.', 'months' => 5, 'rate' => 4.5, 'description' => 'Five-month round · 4.5× XP and credits. Each new round starts with a fresh roster.'],
    'eternal' => ['id' => 'horizon', 'number' => '03', 'name' => 'Eternal', 'motto' => 'Your legacy never resets.', 'months' => null, 'rate' => 1.0, 'description' => 'Permanent world · standard 1× XP and credits. Characters and progress carry forward indefinitely.'],
];

/** Calendar months, clamped to the last day of a short month. */
function add_months(DateTimeImmutable $start, int $months): DateTimeImmutable
{
    $first = $start->modify('first day of this month')->modify("+$months months");
    $day = min((int) $start->format('j'), (int) $first->format('t'));
    return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
}

/** Server history for staff. Never allowed to break the job that reports it. */
function system_event(string $kind, ?string $worldId, string $message): void
{
    try {
        $message = mb_substr($message, 0, 255);
        // A failing job runs every few minutes: one line an hour is enough.
        if (!query('SELECT 1 FROM system_events WHERE kind=? AND message=? AND world_id<=>? AND occurred_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR LIMIT 1', [$kind, $message, $worldId])->fetchColumn()) {
            query('INSERT INTO system_events(kind,world_id,message,occurred_at) VALUES (?,?,?,UTC_TIMESTAMP())', [$kind, $worldId, $message]);
        }
    } catch (Throwable $error) {
        error_log('system_event: ' . $error->getMessage());
    }
}

/** Creates missing worlds and rolls finished rounds over. Safe to run repeatedly (cron and first request). */
function rotate_worlds(?DateTimeImmutable $now = null): void
{
    $utc = new DateTimeZone('UTC');
    $now ??= new DateTimeImmutable('now', $utc);
    $pdo = db();
    if (!query("SELECT GET_LOCK('ironclad_worlds', 10)")->fetchColumn()) {
        return;
    }
    try {
        foreach (WORLD_RULES as $mode => $rule) {
            $row = query('SELECT * FROM servers WHERE mode=? AND is_active=1', [$mode])->fetch();
            $insert = 'INSERT INTO servers(id,mode,round_no,started_at,ends_at) VALUES (?,?,?,?,?)';
            if (!$row) {
                $end = $rule['months'] ? add_months($now, $rule['months'])->format('Y-m-d H:i:s') : null;
                query($insert, [$rule['id'], $mode, 1, $now->format('Y-m-d H:i:s'), $end]);
                continue;
            }
            if (!$row['ends_at'] || new DateTimeImmutable($row['ends_at'], $utc) > $now) {
                continue;
            }
            $start = new DateTimeImmutable($row['ends_at'], $utc);
            $end = add_months($start, $rule['months']);
            while ($end <= $now) {
                $start = $end;
                $end = add_months($start, $rule['months']);
            }
            $pdo->beginTransaction();
            query('UPDATE servers SET is_active=0 WHERE id=?', [$row['id']]);
            query($insert, [$mode . '-' . $start->format('Ymd'), $mode, $row['round_no'] + 1, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]);
            $pdo->commit();
            system_event('round', $mode . '-' . $start->format('Ymd'), "{$rule['name']} round " . ($row['round_no'] + 1) . " started; round {$row['round_no']} was archived");
        }
    } finally {
        query("SELECT RELEASE_LOCK('ironclad_worlds')");
    }
}

function worlds(): array
{
    $rows = query("SELECT * FROM servers WHERE is_active=1 ORDER BY FIELD(mode,'seasonal','blitz','eternal')")->fetchAll();
    if (count($rows) < count(WORLD_RULES)) {
        rotate_worlds();
        return worlds();
    }
    return array_map(fn(array $r) => $r + WORLD_RULES[$r['mode']], $rows);
}

function world(?string $id): ?array
{
    foreach (worlds() as $world) {
        if ($world['id'] === $id) {
            return $world;
        }
    }
    return null;
}

function mode_label(array $world): string
{
    return $world['mode'] === 'eternal' ? 'ETERNAL' : ($world['mode'] === 'seasonal' ? 'SEASON' : 'BLITZ') . " (ROUND {$world['round_no']})";
}
