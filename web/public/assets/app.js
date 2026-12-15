// Campus Food Ordering System - small progressive enhancements.
// The site works without JavaScript; this only adds live refresh,
// countdowns, confirmations and the cash change preview.
(function () {
  'use strict';

  // New-order alerts for the stall's queue page (see 3. Live refresh).
  //   Sound: a short two-tone chime made with the Web Audio API (no file).
  //   Browsers only play sound after the user has clicked on the page, so
  //   the "Sound alerts" button both switches alerts on and unlocks audio.
  var orderAlerts = (function () {
    var KEY = 'cf_order_alerts';
    var toggle = document.querySelector('[data-alerts-toggle]');
    var seen = null, unseen = 0, ctx = null;
    var baseTitle = document.title;
    var on = function () { try { return localStorage.getItem(KEY) !== 'off'; } catch (e) { return true; } };
    var audio = function () {
      var AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) { return null; }
      if (!ctx) { ctx = new AC(); }
      if (ctx.state === 'suspended') { ctx.resume(); }
      return ctx;
    };
    var chime = function () {
      var c = audio();
      if (!c || c.state !== 'running') { return; }
      [880, 1320].forEach(function (freq, i) {
        var o = c.createOscillator(), g = c.createGain(), t = c.currentTime + i * 0.18;
        o.type = 'sine'; o.frequency.value = freq;
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, t + 0.35);
        o.connect(g); g.connect(c.destination); o.start(t); o.stop(t + 0.4);
      });
    };
    var paint = function () {
      if (!toggle) { return; }
      toggle.hidden = false;
      toggle.setAttribute('aria-pressed', on() ? 'true' : 'false');
      toggle.querySelector('span').textContent = on() ? 'Sound alerts on' : 'Sound alerts off';
    };
    var setTitle = function () { document.title = unseen > 0 ? '(' + unseen + ' new) ' + baseTitle : baseTitle; };
    if (toggle) {
      paint();
      toggle.addEventListener('click', function () {
        try { localStorage.setItem(KEY, on() ? 'off' : 'on'); } catch (e) { /* private mode */ }
        paint();
        if (on()) {
          chime();
          if ('Notification' in window && Notification.permission === 'default') { Notification.requestPermission(); }
        }
      });
      // Any click on the page lets the browser play sound later.
      document.addEventListener('pointerdown', function () { if (on()) { audio(); } }, { once: true });
      document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { unseen = 0; setTitle(); }
      });
    }
    return {
      check: function (latest) {
        var stored = null;
        try { stored = parseInt(sessionStorage.getItem('cf_latest_order'), 10); } catch (e) { /* ignore */ }
        if (seen === null) { seen = isNaN(stored) ? latest : Math.min(stored, latest); }
        if (latest > seen) {
          var added = latest - seen;
          if (on()) {
            chime();
            if ('Notification' in window && Notification.permission === 'granted' && document.hidden) {
              try { new Notification('New order #' + latest, { body: 'Open the order queue to see it.', tag: 'cf-new-order' }); } catch (e) { /* ignore */ }
            }
          }
          if (document.hidden) { unseen += added; setTitle(); }
          this.firstNew = seen;
        }
        seen = Math.max(seen, latest);
        try { sessionStorage.setItem('cf_latest_order', String(seen)); } catch (e) { /* ignore */ }
      },
      highlight: function () {
        var from = this.firstNew;
        if (from === undefined) { return; }
        document.querySelectorAll('.ticket[data-order-id]').forEach(function (t) {
          if (parseInt(t.getAttribute('data-order-id'), 10) > from) { t.classList.add('is-new'); }
        });
        this.firstNew = undefined;
      }
    };
  })();

  // 0. Demo chip beside the logo: close its popover on an outside click or Escape.
  function closeDemoChips(except) {
    document.querySelectorAll('details.demo-chip[open]').forEach(function (d) {
      if (d !== except) { d.open = false; }
    });
  }
  document.addEventListener('click', function (ev) {
    closeDemoChips(ev.target.closest ? ev.target.closest('details.demo-chip') : null);
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { closeDemoChips(null); }
  });

  // 1. Confirm destructive actions: <form data-confirm="Cancel this order?">
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) {
      ev.preventDefault();
      return;
    }
    // prevent double submits (e.g. double-clicking "Place order")
    if (form.dataset.sent === '1') {
      ev.preventDefault();
      return;
    }
    form.dataset.sent = '1';
    var btn = form.querySelector('button[type=submit]');
    if (btn) { setTimeout(function () { btn.disabled = true; }, 0); }
  });

  // 2. Countdown timers: <span class="countdown" data-deadline="UNIX_SECONDS">
  function tick() {
    var now = Date.now() / 1000;
    document.querySelectorAll('.countdown[data-deadline]').forEach(function (el) {
      var left = Math.max(0, Math.round(parseFloat(el.dataset.deadline) - now));
      var m = Math.floor(left / 60), s = left % 60;
      el.textContent = left > 0 ? m + ':' + (s < 10 ? '0' : '') + s : 'time is up';
      el.classList.toggle('urgent', left < 180);
    });
  }
  tick();
  setInterval(tick, 1000);

  // 3. Live refresh: <body data-poll-url="..."> returns {"v": "..."}.
  //    When the version changes, a page with a [data-live] region swaps in
  //    the fresh region without reloading; other pages reload. Nothing
  //    happens while the user is typing.
  //    The vendor queue also gets {"latest": <highest order number>}: a
  //    bigger number means a new order, so it beeps, shows a notification
  //    and puts the count in the tab title.
  var pollUrl = document.body.getAttribute('data-poll-url');
  if (pollUrl) {
    var every = (parseInt(document.body.getAttribute('data-poll-every'), 10) || 10) * 1000;
    var version = null;
    var live = document.querySelector('[data-live]');
    var busy = function () {
      var a = document.activeElement;
      return a && (a.tagName === 'INPUT' || a.tagName === 'SELECT' || a.tagName === 'TEXTAREA') && a.value !== '';
    };
    var refresh = function () {
      if (!live || !live.id) { window.location.reload(); return Promise.resolve(); }
      return fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.ok ? r.text() : null; })
        .then(function (html) {
          if (!html) { return; }
          var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById(live.id);
          if (fresh) { live.innerHTML = fresh.innerHTML; } else { window.location.reload(); }
        });
    };
    var poll = function () {
      fetch(pollUrl, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
          if (!data) { return; }
          if (typeof data.latest === 'number') { orderAlerts.check(data.latest); }
          if (version === null) { version = data.v; return; }
          if (data.v !== version && !busy()) {
            version = data.v;
            refresh().then(function () { orderAlerts.highlight(); });
          }
        })
        .catch(function () { /* offline: try again next time */ });
    };
    poll();
    setInterval(poll, every);
  }

  // 4. Bar chart widths (set here because the CSP forbids inline styles)
  document.querySelectorAll('[data-w]').forEach(function (el) {
    el.style.width = Math.max(0, Math.min(100, parseFloat(el.dataset.w) || 0)) + '%';
  });

  // 5. Cash change preview: <input data-total="125.00" class="cash-input"> + <span data-change-for="id">
  document.addEventListener('input', function (ev) {
    var el = ev.target;
    if (!el.dataset || !el.dataset.total) { return; }
    var out = document.querySelector('[data-change-for="' + el.id + '"]');
    if (!out) { return; }
    var given = parseFloat(el.value), total = parseFloat(el.dataset.total);
    if (isNaN(given)) { out.textContent = ''; return; }
    out.textContent = given >= total ? 'Change: ₱' + (given - total).toFixed(2) : 'Short by ₱' + (total - given).toFixed(2);
  });
})();

// 6. Close the account menu when clicking elsewhere or pressing Escape.
(function () {
  document.addEventListener('click', function (ev) {
    document.querySelectorAll('details.menu[open]').forEach(function (d) {
      if (!d.contains(ev.target)) { d.removeAttribute('open'); }
    });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      document.querySelectorAll('details.menu[open]').forEach(function (d) { d.removeAttribute('open'); });
    }
  });
})();

// 7. Menu tabs on the stall page follow the section you are reading.
(function () {
  var nav = document.querySelector('[data-spy]');
  if (!nav || !('IntersectionObserver' in window)) { return; }
  var links = Array.prototype.slice.call(nav.querySelectorAll('a'));
  var setActive = function (id) {
    links.forEach(function (a) {
      var on = a.getAttribute('href') === '#' + id;
      a.classList.toggle('active', on);
      if (on && a.scrollIntoView && nav.scrollWidth > nav.clientWidth) { nav.scrollLeft = a.offsetLeft - 16; }
    });
  };
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) { if (en.isIntersecting) { setActive(en.target.id); } });
  }, { rootMargin: '-140px 0px -60% 0px' });
  links.forEach(function (a) {
    var sec = document.getElementById(a.getAttribute('href').slice(1));
    if (sec) { io.observe(sec); }
  });
})();

// Demo mode: the sample-account buttons on the login page fill in the form.
(function () {
  var email = document.getElementById('email');
  var password = document.getElementById('password');
  if (!email || !password) { return; }
  document.querySelectorAll('.demo-fill').forEach(function (b) {
    b.addEventListener('click', function () {
      email.value = b.getAttribute('data-email');
      password.value = b.getAttribute('data-password');
      password.focus();
    });
  });

  // Filter the sample accounts by group (tabs) and by text (search box).
  var list = document.querySelector('[data-demo-list]');
  var search = document.querySelector('[data-demo-search]');
  var none = document.querySelector('[data-demo-none]');
  var tabs = document.querySelectorAll('[data-demo-role]');
  if (!list || !search) { return; }
  var role = '';
  function apply() {
    var q = search.value.trim().toLowerCase();
    var shown = 0;
    list.querySelectorAll('li').forEach(function (li) {
      var ok = (!role || li.getAttribute('data-role') === role) && (!q || li.getAttribute('data-text').indexOf(q) !== -1);
      li.hidden = !ok;
      if (ok) { shown++; }
    });
    if (none) { none.hidden = shown > 0; }
  }
  tabs.forEach(function (b) {
    b.addEventListener('click', function () {
      role = b.getAttribute('data-demo-role');
      tabs.forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
      apply();
    });
  });
  search.addEventListener('input', apply);
})();

// Dropdowns (<details class="dropdown">): close on an outside click or Escape.
(function () {
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.dropdown[open]').forEach(function (d) {
      if (!d.contains(e.target)) { d.removeAttribute('open'); }
    });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('details.dropdown[open]').forEach(function (d) { d.removeAttribute('open'); });
    }
  });
})();

// Public demo, GCash payment: fill in a made-up reference and GCash number.
(function () {
  var btn = document.querySelector('[data-demo-fill]');
  var ref = document.getElementById('ref_no');
  var mobile = document.getElementById('payer_mobile');
  if (!btn || !ref || !mobile) { return; }
  function digits(n) {
    var s = '';
    for (var i = 0; i < n; i++) { s += Math.floor(Math.random() * 10); }
    return s;
  }
  btn.addEventListener('click', function () {
    ref.value = String(1 + Math.floor(Math.random() * 9)) + digits(12);
    mobile.value = '09' + digits(9);
    ref.focus();
  });
})();
