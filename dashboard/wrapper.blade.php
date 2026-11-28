<link rel="stylesheet" href="/assets/extensions/prmorganizer/dashboard.style.css?v=0.1.4">
<script>
(function () {
  if (window.__prmOrganizerInit) return;
  window.__prmOrganizerInit = true;

  var STORE_KEY = 'prm-organizer:collapsed';
  var ROOT_ID = 'prm-organizer-root';
  var building = false;
  var quietUntil = 0;
  var debounceTimer = null;
  var cache = null;
  var lastSig = '';

  function onDash() {
    var p = (location.pathname || '/').replace(/\/+$/, '') || '/';
    return p === '/';
  }
  function now() { return Date.now(); }

  function loadCollapsed() {
    try { return JSON.parse(localStorage.getItem(STORE_KEY) || '{}') || {}; }
    catch (e) { return {}; }
  }
  function saveCollapsed(map) {
    try { localStorage.setItem(STORE_KEY, JSON.stringify(map || {})); } catch (e) {}
  }

  function cards() {
    return Array.prototype.filter.call(document.querySelectorAll('a[href^="/server/"]'), function (a) {
      return /^\/server\/[A-Za-z0-9-]+$/.test(a.getAttribute('href') || '');
    });
  }
  function identOf(a) {
    return (a.getAttribute('href') || '').replace('/server/', '').replace(/\/+$/, '');
  }
  function signature(list, map) {
    return list.map(function (a) {
      var id = identOf(a);
      var meta = map.servers && map.servers[id];
      return id + ':' + (meta ? meta.egg_id : '?');
    }).join('|');
  }
  function notifyLayoutOnce() {
    quietUntil = now() + 700;
    requestAnimationFrame(function () {
      try { window.dispatchEvent(new Event('resize')); } catch (e) {}
    });
  }

  function listParentOf(list) {
    var p = list[0] && list[0].parentElement;
    if (!p) return null;
    var root = p.closest && p.closest('#' + ROOT_ID);
    if (root && root.parentElement) return root.parentElement;
    return p;
  }

  function ensureRoot(parent) {
    var root = document.getElementById(ROOT_ID);
    if (root && root.parentElement === parent) return root;
    if (root) { try { root.parentNode.removeChild(root); } catch (e) {} }
    root = document.createElement('div');
    root.id = ROOT_ID;
    root.className = 'prm-organizer';
    parent.insertBefore(root, parent.firstChild);
    return root;
  }

  function rescueCards(root, parent) {
    Array.prototype.forEach.call(root.querySelectorAll('a[href^="/server/"]'), function (a) {
      parent.insertBefore(a, root);
    });
    while (root.firstChild) root.removeChild(root.firstChild);
  }

  function applyCollapsed(root) {
    var collapsed = loadCollapsed();
    Array.prototype.forEach.call(root.querySelectorAll('.prm-org-head'), function (head) {
      var key = head.getAttribute('data-egg');
      var on = !!collapsed[key];
      head.classList.toggle('is-collapsed', on);
      head.setAttribute('aria-expanded', on ? 'false' : 'true');
    });
    Array.prototype.forEach.call(root.querySelectorAll('a[data-prm-egg]'), function (a) {
      var key = a.getAttribute('data-prm-egg');
      a.classList.toggle('prm-org-hidden', !!collapsed[key]);
    });
  }

  function build(map) {
    if (!onDash() || building || !map) return;
    if (now() < quietUntil) return;

    var list = cards();
    if (!list.length) return;
    var parent = listParentOf(list);
    if (!parent) return;

    var sig = signature(list, map);
    var rootExisting = document.getElementById(ROOT_ID);
    if (rootExisting && sig && sig === lastSig) {
      var orphans = list.some(function (a) { return !a.closest('#' + ROOT_ID); });
      if (!orphans) {
        applyCollapsed(rootExisting);
        return;
      }
    }

    building = true;
    quietUntil = now() + 600;
    try {
      var root = ensureRoot(parent);
      rescueCards(root, parent);
      list = cards();
      if (!list.length) return;

      var groups = {};
      var order = [];
      list.forEach(function (a) {
        var id = identOf(a);
        var meta = (map.servers && map.servers[id]) || null;
        var eggKey = meta ? ('e' + meta.egg_id) : 'unknown';
        var eggName = meta ? meta.egg : 'Diğer / bilinmeyen';
        if (!groups[eggKey]) {
          groups[eggKey] = { key: eggKey, name: eggName, items: [] };
          order.push(eggKey);
        }
        groups[eggKey].items.push(a);
      });
      order.sort(function (a, b) {
        return groups[a].name.localeCompare(groups[b].name, 'tr');
      });

      var toolbar = document.createElement('div');
      toolbar.className = 'prm-org-toolbar';
      toolbar.innerHTML =
        '<button type="button" data-act="expand">Tümünü aç</button>' +
        '<button type="button" data-act="collapse">Tümünü kapat</button>';
      root.appendChild(toolbar);

      // Dedicated slot for petocharts stats / select-all (NOT inside an egg group)
      var anchor = document.createElement('div');
      anchor.id = 'prm-org-stats-anchor';
      anchor.className = 'prm-org-stats-anchor';
      anchor.setAttribute('aria-hidden', 'true');
      root.appendChild(anchor);

      order.forEach(function (key) {
        var g = groups[key];

        var head = document.createElement('button');
        head.type = 'button';
        head.className = 'prm-org-head';
        head.setAttribute('data-egg', key);
        head.innerHTML =
          '<span class="prm-org-head__chev" aria-hidden="true"></span>' +
          '<span class="prm-org-head__title"></span>' +
          '<span class="prm-org-head__count"></span>';
        head.querySelector('.prm-org-head__title').textContent = g.name;
        head.querySelector('.prm-org-head__count').textContent = String(g.items.length);
        head.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          var state = loadCollapsed();
          state[key] = !state[key];
          saveCollapsed(state);
          applyCollapsed(root);
          notifyLayoutOnce();
        });
        root.appendChild(head);

        // FLAT: cards are siblings under root — never nested in a group body
        g.items.forEach(function (a) {
          a.setAttribute('data-prm-org', '1');
          a.setAttribute('data-prm-egg', key);
          a.style.marginTop = '';
          root.appendChild(a);
        });
      });

      toolbar.onclick = function (e) {
        var btn = e.target.closest('button[data-act]');
        if (!btn) return;
        var act = btn.getAttribute('data-act');
        var state = {};
        order.forEach(function (key) { state[key] = act === 'collapse'; });
        saveCollapsed(state);
        applyCollapsed(root);
        notifyLayoutOnce();
      };

      applyCollapsed(root);
      lastSig = signature(cards().filter(function (a) { return a.closest('#' + ROOT_ID); }), map);
    } finally {
      building = false;
      notifyLayoutOnce();
    }
  }

  function scheduleBuild(force) {
    if (!onDash() || !cache) return;
    if (!force && now() < quietUntil) return;
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(function () { build(cache); }, 100);
  }

  function fetchMap() {
    return fetch('/extensions/prmorganizer/api/map', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' }
    }).then(function (r) {
      if (!r.ok) throw new Error('map ' + r.status);
      return r.json();
    }).then(function (j) {
      cache = j;
      lastSig = '';
      scheduleBuild(true);
    }).catch(function () {});
  }

  var bootTimer = null;
  function boot() {
    if (!onDash()) return;
    lastSig = '';
    fetchMap();
    var tries = 0;
    clearInterval(bootTimer);
    bootTimer = setInterval(function () {
      tries++;
      if (cards().length) {
        scheduleBuild(true);
        clearInterval(bootTimer);
      }
      if (tries > 40) clearInterval(bootTimer);
    }, 250);
  }

  var obs = new MutationObserver(function (mutations) {
    if (!onDash() || !cache || building || now() < quietUntil) return;
    var interesting = false;
    for (var i = 0; i < mutations.length; i++) {
      var m = mutations[i];
      if (m.type !== 'childList') continue;
      for (var j = 0; j < m.addedNodes.length; j++) {
        var n = m.addedNodes[j];
        if (n.nodeType !== 1) continue;
        if (n.id === ROOT_ID || (n.closest && n.closest('#' + ROOT_ID))) continue;
        if (n.matches && n.matches('a[href^="/server/"]')) { interesting = true; break; }
        if (n.querySelector && n.querySelector('a[href^="/server/"]')) { interesting = true; break; }
      }
      if (interesting) break;
    }
    if (!interesting) return;
    if (cards().some(function (a) { return !a.closest('#' + ROOT_ID); })) scheduleBuild(false);
  });

  function startObs() {
    obs.observe(document.getElementById('app') || document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { boot(); startObs(); });
  } else {
    boot();
    startObs();
  }

  var _push = history.pushState;
  history.pushState = function () {
    var r = _push.apply(this, arguments);
    setTimeout(boot, 80);
    return r;
  };
  window.addEventListener('popstate', function () { setTimeout(boot, 80); });
})();
</script>
