<?php
declare(strict_types=1);

const ACCOUNT_ROLES = ['user' => 'User', 'admin' => 'Admin', 'super_admin' => 'Super Admin'];

// Super Admin inherits every existing admin route and login method.
function account_role(array $account): string
{
    return $account['role'] === 'admin' && !empty($account['is_super_admin']) ? 'super_admin' : $account['role'];
}

function is_super_admin(): bool
{
    return logged_in() && account_role(user()) === 'super_admin';
}

function can_manage_account(array $target): bool
{
    return is_super_admin() || (user()['role'] === 'admin' && $target['role'] === 'user');
}

function assignable_roles(): array
{
    return is_super_admin() ? ACCOUNT_ROLES : ['user' => 'User'];
}

// Recheck both roles under lock before writing, including requests from stale forms.
function lock_managed_account(int $id): void
{
    $actor = (int)user()['id'];
    $stmt = db()->prepare('SELECT id, role, is_super_admin FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
    $stmt->execute([$actor, $id]);
    $rows = array_column($stmt->fetchAll(), null, 'id');
    if ($actor === $id || !isset($rows[$actor], $rows[$id])
        || account_role($rows[$actor]) !== account_role(user()) || !can_manage_account($rows[$id])) {
        throw new DomainException('You cannot manage this account.');
    }
}

const BAN_DURATIONS = [
    '1h' => '1 hour', '2h' => '2 hours', '5h' => '5 hours',
    '1d' => '1 day', '1y' => '1 year',
];

function ban_status(array $account): string
{
    $now = time();
    if (($account['ban_end'] ?? 0) <= $now) return 'Active';
    return $account['ban_start'] > $now ? 'Scheduled' : 'Banned';
}

function ban_notice(array $account): string
{
    return 'This account is banned until ' . date('d M Y, H:i:s T', (int)$account['ban_end']) . '.';
}

function ban_time(string $value): int
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        throw new DomainException('Enter a valid start and end date and time.');
    }
    return $date->getTimestamp();
}

function ban_window(string $duration, string $start, string $end): array
{
    $now = new DateTimeImmutable();
    if (isset(BAN_DURATIONS[$duration])) {
        return [$now->getTimestamp(), $now->modify('+' . BAN_DURATIONS[$duration])->getTimestamp()];
    }
    if ($duration !== 'custom') throw new DomainException('Choose a ban duration.');
    $from = ban_time($start);
    $until = ban_time($end);
    if ($until <= $from || $until <= $now->getTimestamp()) {
        throw new DomainException('The end must be after the start and in the future.');
    }
    return [$from, $until];
}
