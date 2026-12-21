/* ============================================================================
   EVENT MANAGEMENT SYSTEM — landing choreography
   Ported from the standalone PEACOCK reference. Reveal at 6.0s, fan at 7.0s,
   and a hard 12s fallback so the page is never blank if the video stalls.
   ========================================================================== */
(() => {
  'use strict';

  const hero = document.querySelector('.lp-hero');
  const video = document.getElementById('heroVideo');
  const playPill = document.querySelector('.play-intro');
  const replayButton = document.querySelector('.replay');
  const root = document.documentElement;

  const REVEAL_AT = 6.0;   // seconds: the UI copy begins to arrive
  const FAN_OPEN = 7.0;    // seconds: the word is covered and the layout settles
  const HARD_FALLBACK = 12000;
  const REDUCE = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  let revealed = false;
  let fanned = false;
  let fallbackTimer = 0;
  let pillTimer = 0;

  /* The header starts transparent over the film and turns solid after the hero. */
  const header = document.querySelector('.site-header');
  if (header && document.body.classList.contains('page-home')) {
    const onScroll = () => header.classList.toggle('is-stuck', window.scrollY > 40);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  // Schedule changes also apply when rotation is disabled, paused or reduced.
  let rotationTimer, phaseTimer;
  function startRotation(group) {
    window.clearInterval(rotationTimer);
    window.clearTimeout(phaseTimer);
    if (!group) return;
    let slides = [...group.querySelectorAll('template[data-href]')].map(template => ({
      href: template.dataset.href,
      content: template.content,
      end: Date.parse(template.content.querySelector('.lp-slide').dataset.end)
    }));
    const cards = [...group.querySelectorAll('.lp-card')];
    if (!cards.length) return;
    const rotating = group.dataset.mode === 'automatic' && slides.length > 1;
    let offset = 0;
    const preload = new Image();
    const update = (advance = false) => {
      window.clearTimeout(phaseTimer);
      const now = Date.now();
      let nextChange = Infinity;
      if (rotating) {
        const first = slides[offset];
        slides = slides.filter(item => item.end > now);
        while (cards.length > slides.length) cards.pop().remove();
        if (slides.length < 2) window.clearInterval(rotationTimer);
        if (!slides.length) {
          group.replaceChildren();
          return;
        }
        const index = slides.indexOf(first);
        offset = index < 0 ? offset % slides.length : (index + Number(advance)) % slides.length;
        const image = slides[(offset + cards.length) % slides.length].content.querySelector('img');
        if (image && preload.getAttribute('src') !== image.getAttribute('src')) preload.src = image.getAttribute('src');
      }
      cards.forEach((card, i) => {
        let content = card.querySelector('.lp-slide');
        const next = rotating ? slides[(offset + i) % slides.length] : null;
        if (next && card.getAttribute('href') !== next.href) {
          const replacement = next.content.querySelector('.lp-slide').cloneNode(true);
          card.href = next.href;
          content.replaceWith(replacement);
          content = replacement;
          if (!REDUCE && content.animate) {
            content.animate([
              { opacity: 0, transform: 'translateX(20%)' },
              { opacity: 1, transform: 'translateX(0)' }
            ], { duration: 420, easing: 'ease-out' });
          }
        }
        const start = Date.parse(content.dataset.start);
        const end = Date.parse(content.dataset.end);
        if (now >= end) {
          card.remove();
          return;
        }
        const live = now >= start;
        const heading = card.querySelector('.lp-card-head');
        const phase = live ? 'live' : 'upcoming';
        if (heading.dataset.phase !== phase) {
          heading.dataset.phase = phase;
          heading.firstElementChild.textContent = `${live ? 'Live' : 'Upcoming'} Event ${card.dataset.slot}`;
        }
        nextChange = Math.min(nextChange, live ? end : start);
      });
      if (Number.isFinite(nextChange)) {
        phaseTimer = window.setTimeout(update, Math.min(nextChange - now, 2147483647));
      } else group.replaceChildren();
    };
    update();
    if (rotating && slides.length > 1) {
      rotationTimer = window.setInterval(() => {
        if (document.hidden || group.contains(document.activeElement) || group.matches(':active')) return;
        update(true);
      }, 5000);
    }
  }
  if (!hero || !video) {
    startRotation(document.querySelector('.highlight-editor .lp-cards'));
    return;
  }

  if (REDUCE) {
    root.classList.add('reduce-motion');
    video.removeAttribute('autoplay');
    video.pause();
  }

  /* --------------------------------------------------------------- reveal */
  function reveal() {
    if (revealed) return;
    revealed = true;
    hero.classList.add('is-revealed');
    startRotation(hero.querySelector('.lp-cards'));
  }

  function fanOpen() {
    if (fanned) return;
    fanned = true;
    hero.classList.add('is-fanned');
    hidePlayPill();
  }

  function armFallback() {
    window.clearTimeout(fallbackTimer);
    fallbackTimer = window.setTimeout(() => {
      reveal();
      if (video.readyState < 2 || (video.paused && !video.ended && !fanned)) {
        hero.classList.add('is-playing');
        if (!video.error && !REDUCE && !video.ended && !fanned) showPlayPill();
      }
    }, HARD_FALLBACK);
  }

  /* ---------------------------------------------------- sample the backdrop */
  function sampleBackdrop() {
    try {
      const vw = video.videoWidth;
      const vh = video.videoHeight;
      if (!vw || !vh) return;

      const sw = Math.max(1, Math.round(vw * 0.04));
      const sh = Math.max(1, Math.round(vh * 0.04));
      const sx = Math.max(0, Math.min(vw - sw, Math.round(vw * 0.94)));
      const sy = Math.max(0, Math.min(vh - sh, Math.round(vh * 0.12)));

      const canvas = document.createElement('canvas');
      canvas.width = 1;
      canvas.height = 1;
      const ctx = canvas.getContext('2d', { willReadFrequently: true });
      if (!ctx) return;

      ctx.drawImage(video, sx, sy, sw, sh, 0, 0, 1, 1);
      const pixel = ctx.getImageData(0, 0, 1, 1).data;
      const r = pixel[0];
      const g = pixel[1];
      const b = pixel[2];

      root.style.setProperty('--bg', `rgb(${r} ${g} ${b})`);
      root.style.setProperty('--ghost', `rgb(${Math.round(r * 0.8)} ${Math.round(g * 0.8)} ${Math.round(b * 0.8)})`);
    } catch (error) {
      // Pixel readback is blocked on file:// and can be blocked by CORS.
      // The CSS --bg and --ghost values remain the fallback.
    }
  }

  // Update just the icons and cards, without replaying the intro or moving focus.
  const cluster = hero.querySelector('[data-highlights]');
  if (cluster) {
    let loading = false;
    const refreshHighlights = async () => {
      if (loading || document.hidden || hero.getBoundingClientRect().bottom < 0) return;
      loading = true;
      try {
        const response = await fetch(cluster.dataset.highlights, { cache: 'no-store' });
        if (!response.ok || response.redirected) return;
        const fragment = document.createElement('template');
        fragment.innerHTML = await response.text();
        for (const selector of ['.lp-avatars', '.lp-cards']) {
          const current = cluster.querySelector(selector);
          const next = fragment.content.querySelector(selector);
          if (!next || current.contains(document.activeElement)) continue;
          if (selector === '.lp-cards') {
            // Rotating cards differ from their initial markup even when the feed is unchanged.
            if (current.dataset.version === next.dataset.version) continue;
            current.replaceWith(next);
            if (revealed) startRotation(next);
          } else if (current.innerHTML !== next.innerHTML) {
            current.replaceChildren(...next.childNodes);
          }
        }
      } catch {
        // Keep the last successful server render when the network is unavailable.
      } finally {
        loading = false;
      }
    };
    window.setInterval(refreshHighlights, 60000);
    document.addEventListener('visibilitychange', refreshHighlights);
  }

  /* ------------------------------------------------------------ playback */
  function markPlaying() {
    hero.classList.add('is-playing');
    hidePlayPill();
  }

  function showPlayPill() {
    if (REDUCE || !playPill) return;
    playPill.hidden = false;
  }

  function hidePlayPill() {
    window.clearTimeout(pillTimer);
    if (playPill) playPill.hidden = true;
  }

  function startPlayback() {
    video.muted = true;
    const promise = video.play();
    if (promise && typeof promise.catch === 'function') {
      promise.catch(() => {
        showPlayPill();
      });
    }
    window.clearTimeout(pillTimer);
    pillTimer = window.setTimeout(() => {
      if (video.paused && !video.ended && video.readyState >= 2 && !video.error) showPlayPill();
    }, 1400);
  }

  function onLoadedData() {
    sampleBackdrop();

    if (REDUCE) {
      prepareReducedMotion();
      return;
    }

    if (video.ended) {
      reveal();
      fanOpen();
      return;
    }

    startPlayback();
    if (!video.paused) markPlaying();
    if (video.currentTime >= REVEAL_AT) reveal();
    if (video.currentTime >= FAN_OPEN) fanOpen();
  }

  function seekToFinalFrame() {
    if (!REDUCE) return;
    video.pause();
    const duration = Number.isFinite(video.duration) ? video.duration : 0;
    if (duration > 0.12) {
      try { video.currentTime = Math.max(0, duration - 0.06); } catch (error) { /* ignore */ }
    }
  }

  function prepareReducedMotion() {
    video.pause();
    hidePlayPill();
    hero.classList.add('is-playing');
    fanOpen();
    reveal();
    seekToFinalFrame();
  }

  /* --------------------------------------------------------------- events */
  if (REDUCE) {
    prepareReducedMotion();
    if (video.readyState >= 1) {
      seekToFinalFrame();
    } else {
      video.addEventListener('loadedmetadata', seekToFinalFrame, { once: true });
    }
    if (video.readyState >= 2) {
      sampleBackdrop();
    } else {
      video.addEventListener('loadeddata', () => {
        sampleBackdrop();
        seekToFinalFrame();
      }, { once: true });
    }
    video.addEventListener('seeked', () => {
      sampleBackdrop();
    });
    video.addEventListener('play', () => {
      if (REDUCE) video.pause();
    });
    armFallback();
  } else {
    if (video.readyState >= 2) {
      onLoadedData();
    } else {
      video.addEventListener('loadeddata', onLoadedData, { once: true });
    }

    video.addEventListener('playing', markPlaying);
    video.addEventListener('play', markPlaying);

    video.addEventListener('timeupdate', () => {
      if (video.currentTime >= REVEAL_AT) reveal();
      if (video.currentTime >= FAN_OPEN) fanOpen();
    });

    video.addEventListener('ended', () => {
      hidePlayPill();
      reveal();
      fanOpen();
      sampleBackdrop();
    });

    video.addEventListener('error', () => {
      hero.classList.remove('is-fanned');
      fanned = false;
      hero.classList.add('has-error', 'is-playing');
      hidePlayPill();
      reveal();
    });

    video.addEventListener('seeked', () => {
      sampleBackdrop();
      if (video.currentTime >= REVEAL_AT) reveal();
      if (video.currentTime >= FAN_OPEN) fanOpen();
    });

    video.addEventListener('loadeddata', sampleBackdrop);
    armFallback();
  }

  if (playPill) {
    playPill.addEventListener('click', () => {
      video.muted = true;
      const promise = video.play();
      if (promise && typeof promise.catch === 'function') {
        promise.catch(() => showPlayPill());
      }
    });
  }

  if (replayButton) {
    replayButton.addEventListener('click', () => {
      window.clearInterval(rotationTimer);
      hero.classList.remove('is-revealed', 'is-fanned', 'is-playing', 'has-error');
      revealed = false;
      fanned = false;
      hidePlayPill();
      window.clearTimeout(pillTimer);

      try {
        video.pause();
        video.currentTime = 0;
      } catch (error) {
        // The video may not have metadata yet; play() below will still restart it.
      }

      video.muted = true;
      startPlayback();
      armFallback();
    });
  }

  /* ------------------------------------------------------- below-fold reveal */
  const observed = Array.from(document.querySelectorAll('[data-observe]'));

  if (REDUCE) {
    observed.forEach((element) => element.classList.add('in-view'));
  } else if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('in-view');
        observer.unobserve(entry.target);
      });
    }, { threshold: 0.14, rootMargin: '0px 0px -4% 0px' });

    observed.forEach((element) => observer.observe(element));
  } else {
    observed.forEach((element) => element.classList.add('in-view'));
  }

  window.addEventListener('pageshow', () => {
    if (!REDUCE && video.readyState >= 2 && !video.paused) markPlaying();
  });
})();
