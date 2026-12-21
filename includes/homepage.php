<?php
declare(strict_types=1);

const HOME_SLOTS = [1, 2];

function homepage_settings(): array
{
    return db()->query('SELECT slot, event_id, is_hidden, display_mode FROM homepage_highlights')
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

function homepage_mode(array $settings): string
{
    // Preserve selections made before a shared mode was available.
    return $settings[1]['display_mode'] ?? (array_filter(array_column($settings, 'event_id')) ? 'permanent' : 'automatic');
}

function homepage_events(string $now, array $settings, bool $all = false): array
{
    $published = "SELECT id, title, category, venue, starts_at, ends_at, status, image_path
        FROM events WHERE status='published'";
    $sql = "$published AND ends_at > ?";
    $all = $all || homepage_mode($settings) === 'automatic';
    $ids = array_filter(array_column($settings, 'event_id'));
    $order = ' ORDER BY starts_at, id';
    $params = [$now];
    if (!$all) {
        // The lower programme lists upcoming events only, even when a pinned card is live.
        $upcoming = "$published AND starts_at > ?";
        if ($ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $sql = "($upcoming $order LIMIT 3) UNION ($sql AND id IN ($marks))";
            $params = [$now, $now, ...array_values($ids)];
        } else {
            $sql = $upcoming;
            $order .= ' LIMIT 3';
        }
    }
    $stmt = db()->prepare($sql . $order);
    $stmt->execute($params);
    return array_column($stmt->fetchAll(), null, 'id');
}

function homepage_cards(array $settings, array $events): array
{
    $cards = [];
    $automatic = homepage_mode($settings) === 'automatic';
    foreach (HOME_SLOTS as $slot) {
        $choice = $settings[$slot] ?? [];
        if (!empty($choice['is_hidden'])) continue;
        $id = $automatic ? null : ($choice['event_id'] ?? null);
        if (!$automatic && isset($choice['display_mode']) && !isset($events[$id])) continue;
        $cards[$slot] = ['event' => $events[$id] ?? null];
        unset($events[$id]);
    }
    foreach ($cards as $slot => $card) {
        $cards[$slot]['event'] ??= array_shift($events);
        if (!$cards[$slot]['event']) unset($cards[$slot]);
    }
    return $cards;
}

function render_home_slide(array $event): void
{
    $image = event_image_url($event['image_path']);
    ?>
    <span class="lp-slide" data-start="<?= e(event_iso($event['starts_at'])) ?>" data-end="<?= e(event_iso($event['ends_at'])) ?>">
        <span class="lp-thumb">
            <?php if ($image): ?><img src="<?= e($image) ?>" alt="" decoding="async"><?php endif; ?>
            <span class="lp-thumb-cap"><span><?= e($event['category']) ?></span><b>↗</b></span>
        </span>
        <span class="lp-feature-title"><?= e($event['title']) ?></span>
        <span class="lp-card-stat"><?= date('d M · g:i A', strtotime($event['starts_at'])) ?></span>
    </span>
    <?php
}

function render_homepage_cards(array $settings, array $events): void
{
    $mode = homepage_mode($settings);
    $cards = homepage_cards($settings, $events);
    $slides = $mode === 'automatic' && $cards && count($events) > 1 ? $events : [];
    $version = hash('sha256', serialize([$mode, $cards, $slides]));
    echo '<div class="lp-cards" data-mode="' . e($mode) . '" data-version="' . $version . '">';
    foreach ($cards as $slot => $card):
        $event = $card['event'];
        ?>
        <a class="lp-card rv" data-slot="<?= $slot ?>" style="--d:<?= 6 + $slot ?>" href="<?= e(url('event-detail.php?id=' . $event['id'])) ?>">
            <?php $live = event_live_state($event) === 'ongoing'; ?>
            <span class="lp-card-head" data-phase="<?= $live ? 'live' : 'upcoming' ?>"><span><?= $live ? 'Live' : 'Upcoming' ?> Event <?= $slot ?></span></span>
            <?php render_home_slide($event); ?>
        </a>
    <?php endforeach;
    // Inert templates avoid downloading the entire image collection on page load.
    foreach ($slides as $event) {
        echo '<template data-href="' . e(url('event-detail.php?id=' . $event['id'])) . '">';
        render_home_slide($event);
        echo '</template>';
    }
    echo '</div>';
}

function render_homepage_members(): void
{
    // Only the fallback initial and opaque photo reference are needed here.
    $members = db()->query("SELECT LEFT(TRIM(u.name),1) AS name, u.photo_path, COUNT(*) OVER () AS total
        FROM users u LEFT JOIN user_bans b ON b.user_id=u.id
        WHERE b.user_id IS NULL OR b.ban_start > UNIX_TIMESTAMP() OR b.ban_end <= UNIX_TIMESTAMP()
        ORDER BY u.created_at DESC, u.id DESC LIMIT 6")->fetchAll();
    foreach ($members as $member) echo avatar_html($member, 'avatar-chip');
    $extra = (int)($members[0]['total'] ?? 0) - count($members);
    if ($extra > 0) echo '<span class="avatar-chip">+' . $extra . '</span>';
}
