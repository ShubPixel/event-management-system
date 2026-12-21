<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/homepage.php';

$today = date('Y-m-d H:i:s');

$settings = homepage_settings();
$highlights = homepage_events($today, $settings);
if (isset($_GET['highlights'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo '<div class="lp-avatars">';
    render_homepage_members();
    echo '</div>';
    render_homepage_cards($settings, $highlights);
    exit;
}

$events = array_slice(array_filter($highlights, static fn($event) => $event['starts_at'] > $today), 0, 3);
$totalsQuery = db()->prepare("SELECT COUNT(*) AS events, COALESCE(SUM(capacity), 0) AS seats FROM events WHERE status = 'published' AND ends_at > ?");
$totalsQuery->execute([$today]);
$totals = $totalsQuery->fetch();
$registrations = (int)db()->query("SELECT COUNT(*) FROM event_registrations WHERE interest_status = 'registered'")->fetchColumn();
$rating = db()->query("SELECT ROUND(AVG(rating), 1) FROM feedback WHERE event_id IS NOT NULL")->fetchColumn();

$eventCount = (int)($totals['events'] ?? count($events));
$seatCount = (int)($totals['seats'] ?? 0);
$categories = event_categories();

$pageTitle = 'Discover and attend events';
header('Cache-Control: private, no-store');
render_header($pageTitle);
?>

<section class="lp-hero" id="top" aria-label="Event Management System — cinematic event discovery">
    <div class="lp-hero-media" aria-hidden="true">
        <video id="heroVideo"
               src="<?= e(url('assets/hero.mp4')) ?>"
               muted
               autoplay
               playsinline
               preload="auto"
               tabindex="-1"></video>
    </div>
    <div class="lp-hero-overlay" aria-hidden="true"></div>
    <div class="giant-word" aria-hidden="true">EVENTS</div>

    <div class="lp-hero-inner">
        <div class="lp-copy">
            <p class="lp-eyebrow rv" style="--d:0">Event Management System</p>
            <h1 class="rv" style="--d:1">Gather for the<br>moments that <em>matter.</em></h1>
            <p class="lp-lede rv" style="--d:2">One calm home for the whole programme: discover what&rsquo;s on, reserve your place, and carry a QR pass that opens the door.</p>
            <div class="lp-actions">
                <a class="lp-cta rv" style="--d:3" href="#programme">
                    <span>Browse the programme</span>
                    <span class="arrow" aria-hidden="true">↗</span>
                </a>
                <a class="lp-secondary rv" style="--d:4" href="#field-notes">How it works <span aria-hidden="true">↗</span></a>
            </div>
        </div>

        <aside class="lp-cluster" aria-label="Programme highlights" data-highlights="<?= e(url('index.php?highlights=1')) ?>">
            <div class="lp-avatars rv" style="--d:5" role="img" aria-label="Registered members"><?php render_homepage_members(); ?></div>
            <p class="lp-trust rv" style="--d:6"><?= $eventCount ?> <?= $eventCount === 1 ? 'event' : 'events' ?> on the programme<br><?= number_format($seatCount) ?> <?= $seatCount === 1 ? 'seat' : 'seats' ?>, one quiet system</p>

            <?php render_homepage_cards($settings, $highlights); ?>
            <?php if (is_super_admin()): ?><a class="text-link" href="<?= e(url('admin/homepage.php')) ?>">Manage highlights ↗</a><?php endif; ?>
        </aside>
    </div>

    <footer class="lp-strip rv" style="--d:9">
        <span><b>PROGRAMME <?= str_pad((string)$eventCount, 2, '0', STR_PAD_LEFT) ?></b> <em><?= $eventCount === 1 ? 'one event live' : $eventCount . ' events live' ?></em></span>
        <span>KOLKATA · 22.57° N · <?= date('Y') ?></span>
        <button class="lp-replay replay" type="button" aria-label="Replay the cinematic intro">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.3-5.7"/><path d="M4 4v5h5"/></svg>
            Replay
        </button>
    </footer>

    <button class="play-intro" type="button" hidden><span aria-hidden="true">▶</span> Play intro</button>
</section>

<section class="lp-programme container" id="programme" aria-labelledby="programme-title">
    <header class="lp-sec-head" data-observe>
        <div>
            <span class="lp-kicker">01 — The programme</span>
            <h2 id="programme-title">What&rsquo;s on, <em>next.</em></h2>
        </div>
        <a class="lp-sec-link" href="<?= e(url('events.php')) ?>">All events <span aria-hidden="true">↗</span></a>
    </header>

    <form class="lp-search" action="<?= e(url('events.php')) ?>" method="get" role="search" data-observe>
        <?= theme_icon('search') ?>
        <label class="sr-only" for="lp-programme-search">Search events, keywords or venues</label>
        <input id="lp-programme-search" type="search" name="q" placeholder="Search events, keywords or venues…">
        <button class="button button-small" type="submit">Find your event <span aria-hidden="true">↗</span></button>
    </form>

    <div class="lp-filters" data-observe>
        <a class="active" href="<?= e(url('events.php')) ?>">All</a>
        <?php foreach ($categories as $category): ?>
            <a href="<?= e(url('events.php?category='.rawurlencode($category))) ?>"><?= e($category) ?></a>
        <?php endforeach; ?>
    </div>

    <div class="event-grid">
        <?php foreach ($events as $event) render_event_card($event); ?>
        <?php if (!$events): ?>
            <div class="empty-state" style="grid-column:1/-1">
                <span class="empty-icon"><?= theme_icon('calendar') ?></span>
                <h3>The next programme is being written</h3>
                <p>Events appear here as soon as they are published. Check back soon.</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="lp-notes" id="field-notes" aria-labelledby="notes-title">
    <div class="container">
        <header class="lp-sec-head" data-observe>
            <div>
                <span class="lp-kicker">02 — Field notes</span>
                <h2 id="notes-title">It lands, it settles, then the room <em>opens.</em></h2>
            </div>
            <p style="max-width:430px;color:var(--ink-3);font-size:13.5px;margin:0">A good event doesn&rsquo;t show everything at once. It lands, settles, and only then opens the whole experience in one move — which is exactly how this system is built.</p>
        </header>

        <div class="lp-bento">
            <article class="lp-note lp-note--dark" data-observe aria-labelledby="note-1-title">
                <p class="lp-note-label"><span>NOTE 01 · ENTRY</span><b>QR</b></p>
                <h3 id="note-1-title">Everything opens at the door</h3>
                <p>Every registration issues a personal pass: event, date, seat and a unique code. One scan at the entrance confirms the person, not just the ticket.</p>

                <div class="lp-fan">
                    <svg viewBox="0 0 440 300" role="img" aria-labelledby="fan-title">
                        <title id="fan-title">A fan of nine eye-spot marks opening from rest to full display</title>
                        <path class="fan-ring" d="M28 249 A 200 200 0 0 1 412 249"/>
                        <path class="fan-spine" d="M220 285 L220 120"/>
                        <g>
                            <line class="fan-line" style="--i:0" x1="220" y1="285" x2="60.6" y2="251.1"/>
                            <line class="fan-line" style="--i:1" x1="220" y1="285" x2="81.8" y2="198.6"/>
                            <line class="fan-line" style="--i:2" x1="220" y1="285" x2="117.4" y2="158.3"/>
                            <line class="fan-line" style="--i:3" x1="220" y1="285" x2="165.6" y2="131.3"/>
                            <line class="fan-line" style="--i:4" x1="220" y1="285" x2="220" y2="122"/>
                            <line class="fan-line" style="--i:5" x1="220" y1="285" x2="274.4" y2="131.3"/>
                            <line class="fan-line" style="--i:6" x1="220" y1="285" x2="322.6" y2="158.3"/>
                            <line class="fan-line" style="--i:7" x1="220" y1="285" x2="358.2" y2="198.6"/>
                            <line class="fan-line" style="--i:8" x1="220" y1="285" x2="379.4" y2="251.1"/>

                            <g transform="translate(29.3 244.5) rotate(-78)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(54.6 181.7) rotate(-58)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(97.3 133.5) rotate(-39)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(154.9 101.2) rotate(-19.5)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(220 90) rotate(0)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(285.1 101.2) rotate(19.5)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(342.7 133.5) rotate(39)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(385.4 181.7) rotate(58)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                            <g transform="translate(410.7 244.5) rotate(78)"><ellipse class="fan-eye" rx="10" ry="17"/></g>
                        </g>
                    </svg>
                    <div class="fan-legend"><span>Reserved</span><span class="legend-line" aria-hidden="true"></span><span class="open">Checked in</span></div>
                </div>

                <p class="lp-note-foot">Personal passes · one scan · no queues</p>
            </article>

            <article class="lp-note" data-observe aria-labelledby="note-2-title">
                <p class="lp-note-label"><span>NOTE 02 · COLOUR</span><b>03</b></p>
                <h3 id="note-2-title">Event status at a glance</h3>
                <p>Check the colour to see whether an event is coming up, happening now or already over.</p>
                <div class="lp-swatches" aria-hidden="true">
                    <span class="lp-swatch lp-swatch--upcoming"></span>
                    <span class="lp-swatch lp-swatch--live"></span>
                    <span class="lp-swatch lp-swatch--finished"></span>
                </div>
                <div class="lp-swatches lp-swatches--labels">
                    <span>Green <strong>Upcoming</strong></span>
                    <span>Red <strong>Live</strong></span>
                    <span>White <strong>Finished</strong></span>
                </div>
            </article>

            <article class="lp-note" data-observe aria-labelledby="note-3-title">
                <p class="lp-note-label"><span>NOTE 03 · RENEWAL</span><b>↺</b></p>
                <h3 id="note-3-title">Feedback closes the loop</h3>
                <p>After the last guest leaves, a short rating and a few honest words go straight back to the organisers — so the next programme starts brighter.</p>
                <p class="lp-lesson"><span aria-hidden="true">→</span> ATTEND, REFLECT, IMPROVE</p>
            </article>

            <article class="lp-note lp-note--wide" data-observe aria-labelledby="note-4-title">
                <div>
                    <p class="lp-note-label"><span>NOTE 04 · HOME</span><b>ONE</b></p>
                    <h3 id="note-4-title">One calm place for the whole programme</h3>
                    <p>Discovery, registration, passes, check-in and reports share a single home — for attendees and organisers alike.</p>
                </div>
                <div class="lp-eye" aria-hidden="true">
                    <svg viewBox="0 0 180 180">
                        <g fill="none">
                            <circle cx="90" cy="90" r="74" stroke="#B8862A" stroke-width="1" stroke-dasharray="2 8" opacity=".8"/>
                            <circle cx="90" cy="90" r="60" stroke="#0E7A5F" stroke-width="1.2" opacity=".7"/>
                            <circle cx="90" cy="90" r="45" stroke="#1F55A8" stroke-width="1.6" opacity=".8"/>
                            <circle cx="90" cy="90" r="30" stroke="#B8862A" stroke-width="1.4" opacity=".85"/>
                            <circle cx="90" cy="90" r="16" fill="#1F55A8" opacity=".9"/>
                            <circle cx="90" cy="90" r="6" fill="#0E7A5F"/>
                            <circle cx="90" cy="90" r="2" fill="#E2B85A"/>
                        </g>
                        <g fill="#E2B85A">
                            <circle cx="90" cy="10" r="3"/><circle cx="149" cy="31" r="2.4"/>
                            <circle cx="170" cy="90" r="3"/><circle cx="149" cy="149" r="2.4"/>
                            <circle cx="90" cy="170" r="3"/><circle cx="31" cy="149" r="2.4"/>
                            <circle cx="10" cy="90" r="3"/><circle cx="31" cy="31" r="2.4"/>
                        </g>
                    </svg>
                </div>
            </article>
        </div>

        <div class="lp-band" data-observe aria-label="Programme statistics">
            <div>
                <span>EVENTS</span>
                <strong><?= str_pad((string)$eventCount, 2, '0', STR_PAD_LEFT) ?> <em>live</em></strong>
                <div class="lp-ruler" aria-hidden="true"><i style="--w:82%"></i></div>
                <small>Published and open</small>
            </div>
            <div>
                <span>SEATS</span>
                <strong><?= number_format($seatCount) ?></strong>
                <div class="lp-band-dots" aria-hidden="true"><i style="--i:0"></i><i style="--i:1"></i><i style="--i:2"></i><i style="--i:3"></i><i style="--i:4"></i></div>
                <small>Across the programme</small>
            </div>
            <div>
                <span>CATEGORIES</span>
                <strong><?= count($categories) ?></strong>
                <div class="lp-colourbar" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
                <small>Design, music, tech &amp; more</small>
            </div>
            <div>
                <span>REGISTERED</span>
                <strong><?= number_format($registrations) ?><?= $rating ? ' <em>' . e((string)$rating) . '★</em>' : '' ?></strong>
                <svg class="lp-arc" viewBox="0 0 120 30" aria-hidden="true"><path pathLength="100" d="M6 26 A 54 54 0 0 1 114 26"/></svg>
                <small><?= $rating ? 'Average attendee rating' : 'Places taken so far' ?></small>
            </div>
        </div>

        <div class="lp-close" data-observe>
            <span class="lp-kicker">03 — Your next room</span>
            <h2>Pick a date. Reserve a place. Step into the <em>full colour.</em></h2>
            <p>From the first invitation to the last thank-you, the Event Management System keeps the whole experience in one place.</p>
            <a class="lp-cta" href="<?= e(logged_in() ? url('events.php') : url('register.php')) ?>">
                <span><?= logged_in() ? 'Explore events' : 'Create your account' ?></span>
                <span class="arrow" aria-hidden="true">↗</span>
            </a>
        </div>
    </div>
</section>

<?php render_footer(); ?>
