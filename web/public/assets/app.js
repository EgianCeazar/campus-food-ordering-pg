// Campus Food Ordering System - small progressive enhancements.
// The site works without JavaScript; this only adds live refresh,
// countdowns, confirmations and the cash change preview.
(function () {
  'use strict';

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
  //    The page reloads when the version changes, unless the user is typing.
  var pollUrl = document.body.getAttribute('data-poll-url');
  if (pollUrl) {
    var every = (parseInt(document.body.getAttribute('data-poll-every'), 10) || 10) * 1000;
    var version = null;
    var busy = function () {
      var a = document.activeElement;
      return a && (a.tagName === 'INPUT' || a.tagName === 'SELECT' || a.tagName === 'TEXTAREA') && a.value !== '';
    };
    var poll = function () {
      fetch(pollUrl, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
          if (!data) { return; }
          if (version === null) { version = data.v; return; }
          if (data.v !== version && !busy()) { window.location.reload(); }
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
})();
