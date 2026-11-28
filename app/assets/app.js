/* CloudBites front-end: plain JavaScript, no libraries. */
(function () {
  'use strict';

  var CB = window.CB || {};
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };

  /* ---------------- helpers ---------------- */
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function money(n) { return (CB.currency || '₹') + Number(n || 0).toLocaleString('en-IN'); }

  var skew = 0; // server clock minus browser clock, in seconds
  function nowSec() { return Date.now() / 1000 + skew; }
  function clock(ts) { return new Date(ts * 1000).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); }
  function ago(ts) {
    var s = Math.max(0, Math.round(nowSec() - ts));
    if (s < 10) return 'just now';
    if (s < 60) return s + 's ago';
    if (s < 3600) return Math.floor(s / 60) + ' min ago';
    if (s < 86400) return Math.floor(s / 3600) + ' h ago';
    return new Date(ts * 1000).toLocaleDateString();
  }
  function duration(s) {
    s = Math.max(0, Math.round(s));
    if (s < 60) return s + 's';
    if (s < 3600) return Math.floor(s / 60) + 'm ' + (s % 60) + 's';
    return Math.floor(s / 3600) + 'h ' + Math.floor((s % 3600) / 60) + 'm';
  }
  function chip(id, hue, extra) {
    return '<span class="node-chip" style="--hue:' + Number(hue || 0) + '">' + esc(id) + (extra ? ' · ' + esc(extra) : '') + '</span>';
  }
  function thumb(d) {
    var inner = d.image ? '<img src="' + esc(d.image) + '" alt="">' : esc(d.emoji || '🍽️');
    return '<span class="thumb" style="--hue:' + Number(d.hue || 0) + '">' + inner + '</span>';
  }

  // localStorage can be unavailable (private mode, blocked storage): never let that break the page.
  var store = {
    get: function (k, d) { try { var v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
    set: function (k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* ignore */ } }
  };

  var toastTimer;
  function toast(msg, type) {
    var t = $('#toast');
    if (!t) return;
    t.textContent = msg;
    t.className = 'toast show' + (type ? ' ' + type : '');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.className = 'toast'; }, 2800);
  }

  function api(action, opts) {
    opts = opts || {};
    var url = 'api.php?action=' + encodeURIComponent(action);
    if (opts.query) url += '&' + new URLSearchParams(opts.query).toString();
    var init = { method: opts.body ? 'POST' : 'GET', cache: 'no-store', headers: {}, credentials: 'same-origin' };
    if (opts.body instanceof FormData) {
      init.body = opts.body;
    } else if (opts.body) {
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(opts.body);
    }
    return fetch(url, init).then(function (res) {
      return res.json().catch(function () {
        throw new Error('The server sent an unexpected response (HTTP ' + res.status + ').');
      }).then(function (data) {
        if (typeof data.now === 'number') skew = data.now - Date.now() / 1000;
        if (!res.ok) throw new Error(data.error || 'Request failed (HTTP ' + res.status + ').');
        return data;
      });
    });
  }

  /* ---------------- cart (kept in the browser) ---------------- */
  var menuById = {};
  (CB.menu || []).forEach(function (d) { menuById[d.id] = d; });

  var Cart = {
    get: function () { return store.get('cb_cart', {}); },
    save: function (c) { store.set('cb_cart', c); renderCartBadges(); },
    qty: function (id) { return this.get()[id] || 0; },
    add: function (id, delta) {
      var c = this.get();
      var q = Math.max(0, Math.min(20, (c[id] || 0) + delta));
      if (q) c[id] = q; else delete c[id];
      this.save(c);
      return q;
    },
    clear: function () { this.save({}); },
    lines: function () {
      var c = this.get();
      return Object.keys(c).filter(function (id) { return menuById[id]; })
        .map(function (id) { return { d: menuById[id], qty: c[id] }; });
    }
  };

  function renderCartBadges() {
    var c = Cart.get();
    var count = Object.keys(c).reduce(function (a, k) { return a + c[k]; }, 0);
    $$('[data-cart-count]').forEach(function (el) { el.textContent = count; });
    var bar = $('#cart-bar');
    if (bar) {
      var total = Cart.lines().reduce(function (a, l) { return a + l.d.price * l.qty; }, 0);
      bar.hidden = count === 0;
      $('#cart-bar-text').textContent = count + (count === 1 ? ' item' : ' items') + ' · ' + money(total);
    }
  }

  function stepperHtml(q) {
    return '<div class="stepper"><button type="button" data-d="-1" aria-label="Remove one">−</button><span>' + q +
      '</span><button type="button" data-d="1" aria-label="Add one">+</button></div>';
  }

  /* ---------------- page: menu ---------------- */
  function initMenu() {
    function renderQty(box) {
      var d = menuById[box.getAttribute('data-qty-for')];
      if (!d || !d.available) { box.innerHTML = '<span class="soldout-label">Sold out</span>'; return; }
      var q = Cart.qty(d.id);
      box.innerHTML = q ? stepperHtml(q) : '<button type="button" class="btn-add" data-d="1">ADD</button>';
    }
    $$('[data-qty-for]').forEach(renderQty);

    $('#menu-grid').addEventListener('click', function (e) {
      var b = e.target.closest('button[data-d]');
      if (!b) return;
      var box = b.closest('[data-qty-for]');
      var id = box.getAttribute('data-qty-for');
      var delta = Number(b.getAttribute('data-d'));
      var q = Cart.add(id, delta);
      renderQty(box);
      if (delta > 0 && q === 1) toast(menuById[id].name + ' added to cart');
    });

    var cat = '', term = '';
    function applyFilter() {
      var shown = 0;
      $$('.dish').forEach(function (el) {
        var ok = (!cat || el.getAttribute('data-cat') === cat) && (!term || el.getAttribute('data-search').indexOf(term) !== -1);
        el.hidden = !ok;
        if (ok) shown++;
      });
      $('#no-results').hidden = shown > 0;
    }
    $('#chips').addEventListener('click', function (e) {
      var c = e.target.closest('.chip');
      if (!c) return;
      $$('.chip', $('#chips')).forEach(function (x) { x.classList.toggle('active', x === c); });
      cat = c.getAttribute('data-cat');
      applyFilter();
    });
    $('#search').addEventListener('input', function (e) {
      term = e.target.value.trim().toLowerCase();
      applyFilter();
    });
  }

  /* ---------------- page: cart ---------------- */
  function initCart() {
    var form = $('#checkout-form');
    var saved = store.get('cb_customer', {});
    ['name', 'phone', 'address'].forEach(function (k) { if (saved[k]) form.elements[k].value = saved[k]; });

    function render() {
      var lines = Cart.lines();
      $('#cart-root').hidden = !lines.length;
      $('#cart-empty').hidden = !!lines.length;
      if (!lines.length) return;

      $('#cart-items').innerHTML = lines.map(function (l) {
        var d = l.d;
        return '<div class="cart-line" data-id="' + esc(d.id) + '">' + thumb(d) +
          '<div><div class="cl-name"><span class="veg-mark ' + (d.veg ? 'veg' : 'nonveg') + '"></span>' + esc(d.name) + '</div>' +
          '<div class="muted">' + money(d.price) + (d.available ? '' : ' · <span class="warn">Sold out, please remove</span>') + '</div></div>' +
          stepperHtml(l.qty) + '<div class="cl-total">' + money(d.price * l.qty) + '</div></div>';
      }).join('');

      var sub = lines.reduce(function (a, l) { return a + l.d.price * l.qty; }, 0);
      var fee = sub >= CB.freeAbove ? 0 : CB.deliveryFee;
      $('#bill').innerHTML =
        '<div class="bill-row"><span>Item total</span><span>' + money(sub) + '</span></div>' +
        '<div class="bill-row"><span>Delivery fee</span><span>' + (fee ? money(fee) : '<b style="color:var(--ok)">FREE</b>') + '</span></div>' +
        '<div class="bill-row total"><span>To pay</span><span>' + money(sub + fee) + '</span></div>' +
        (fee ? '<p class="bill-hint">Add ' + money(CB.freeAbove - sub) + ' more for free delivery 🛵</p>' : '');
    }

    $('#cart-items').addEventListener('click', function (e) {
      var b = e.target.closest('button[data-d]');
      if (!b) return;
      Cart.add(b.closest('.cart-line').getAttribute('data-id'), Number(b.getAttribute('data-d')));
      render();
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!form.reportValidity()) return;
      var btn = $('#place-btn');
      var body = {
        name: form.elements.name.value,
        phone: form.elements.phone.value,
        address: form.elements.address.value,
        note: form.elements.note.value,
        payment: (form.querySelector('input[name=payment]:checked') || {}).value || 'cod',
        items: Cart.lines().map(function (l) { return { id: l.d.id, qty: l.qty }; })
      };
      store.set('cb_customer', { name: body.name, phone: body.phone, address: body.address });
      btn.disabled = true;
      btn.textContent = 'Placing order…';
      api('place_order', { body: body }).then(function (res) {
        Cart.clear();
        var recent = store.get('cb_orders', []).filter(function (x) { return x !== res.order.id; });
        recent.unshift(res.order.id);
        store.set('cb_orders', recent.slice(0, 5));
        location.href = 'track.php?id=' + encodeURIComponent(res.order.id) + '&new=1';
      }).catch(function (err) {
        toast(err.message, 'error');
        btn.disabled = false;
        btn.textContent = 'Place order';
      });
    });

    render();
  }

  /* ---------------- page: track ---------------- */
  function initTrack() {
    var view = $('#order-view');
    var id = view.getAttribute('data-order-id');
    var recent = store.get('cb_orders', []);
    if (recent.length) {
      $('#recent-orders').innerHTML = '<span>Your recent orders:</span>' + recent.map(function (r) {
        return '<a class="chip" href="track.php?id=' + encodeURIComponent(r) + '">' + esc(r) + '</a>';
      }).join('');
    }
    if (!id) return;
    var isNew = /[?&]new=1/.test(location.search);

    function render(o, servedBy) {
      var steps = CB.steps || [];
      var reached = {};
      o.history.forEach(function (h) { reached[h.status] = h; });
      var cur = -1;
      steps.forEach(function (s, i) { if (s[0] === o.status) cur = i; });

      var stepper = o.status === 'cancelled'
        ? '<div class="cancel-banner">This order was cancelled by the restaurant.</div>'
        : '<ol class="steps">' + steps.map(function (s, i) {
          var done = i < cur || (i === cur && o.status === 'delivered');
          var cls = done ? 'done' : (i === cur ? 'current' : '');
          return '<li class="' + cls + '"><span class="step-dot">' + (done ? '✓' : i + 1) + '</span><div><b>' + esc(s[1]) + '</b>' +
            '<small>' + (reached[s[0]] ? clock(reached[s[0]].at) : (i === cur + 1 ? 'Up next' : '')) + '</small></div></li>';
        }).join('') + '</ol>';

      var eta = o.status === 'delivered' ? 'Delivered at ' + clock(reached.delivered.at)
        : o.status === 'cancelled' ? 'Cancelled' : 'Arriving by ' + clock(o.created + 35 * 60);

      var items = o.items.map(function (i) {
        return '<li><span>' + esc(i.emoji) + ' ' + i.qty + ' × ' + esc(i.name) + '</span><span>' + money(i.price * i.qty) + '</span></li>';
      }).join('');

      var trail = o.history.map(function (h) {
        var label = h.status === 'cancelled' ? 'Cancelled' : ((steps.filter(function (s) { return s[0] === h.status; })[0] || [0, h.status])[1]);
        return '<li><b>' + esc(label) + '</b> <span class="muted">at ' + clock(h.at) + ' by</span> ' + chip(h.by, h.hue, h.az) + '</li>';
      }).join('') + '<li><b>This refresh</b> <span class="muted">served by</span> ' + chip(servedBy.id, servedBy.hue, servedBy.az) + '</li>';

      view.innerHTML =
        (isNew ? '<div class="success-banner"><span class="big">🎉</span><div><b>Order placed! Thank you, ' + esc(o.name) + '.</b><br>Save your order ID: <b>' + esc(o.id) + '</b></div></div>' : '') +
        '<div class="order-grid"><section class="card">' +
        '<div class="order-head"><div><h2>Order #' + esc(o.id) + '</h2><span class="muted">Placed ' + ago(o.created) + ' · ' + esc(eta) + '</span></div>' +
        '<span class="status-badge ' + esc(o.status) + '">' + esc(o.status === 'cancelled' ? 'Cancelled' : steps[cur] ? steps[cur][1] : o.status) + '</span></div>' +
        stepper + '</section>' +
        '<div><section class="card"><h2 class="card-title">Order summary</h2><ul class="item-list">' + items + '</ul>' +
        '<div class="bill-row"><span>Item total</span><span>' + money(o.subtotal) + '</span></div>' +
        '<div class="bill-row"><span>Delivery fee</span><span>' + (o.delivery ? money(o.delivery) : 'FREE') + '</span></div>' +
        '<div class="bill-row total"><span>Total · ' + esc(o.payment_label) + '</span><span>' + money(o.total) + '</span></div>' +
        '<p class="muted small" style="margin-top:12px">Deliver to ' + esc(o.name) + ' (' + esc(o.phone) + '), ' + esc(o.address) + '</p></section>' +
        '<section class="card" style="margin-top:20px"><h2 class="card-title">☁️ Cloud trail</h2><ul class="trail">' + trail + '</ul>' +
        '<p class="hint">Different servers handled this order, yet they all see the same data, because it lives on shared EFS storage.</p></section></div></div>';
    }

    function load() {
      api('order', { query: { id: id } }).then(function (res) {
        render(res.order, res.served_by);
        setTimeout(load, 4000);
      }).catch(function (err) {
        view.innerHTML = '<div class="card empty-state"><div class="big">🔍</div><h2>' + esc(err.message) + '</h2><p class="muted">Check the order ID and try again.</p></div>';
      });
    }
    load();
  }

  /* ---------------- page: kitchen ---------------- */
  function initKitchen() {
    if (!$('#board')) return; // PIN screen
    var next = {
      placed: ['preparing', 'Start preparing'],
      preparing: ['out_for_delivery', 'Send out'],
      out_for_delivery: ['delivered', 'Mark delivered']
    };
    var lastJson = '';
    var lastServer = null;

    function renderBoard(res) {
      var s = res.stats;
      $('#stats').innerHTML =
        '<div class="stat"><div class="label">Orders today</div><div class="value">' + s.today + '</div></div>' +
        '<div class="stat"><div class="label">Revenue today</div><div class="value">' + money(s.revenue) + '</div></div>' +
        '<div class="stat"><div class="label">Active orders</div><div class="value">' + s.active + '</div></div>' +
        '<div class="stat"><div class="label">This refresh served by</div><div class="value" style="font-size:15px;margin-top:8px">' +
        chip(lastServer.id, lastServer.hue, lastServer.az) + '</div></div>';

      var json = JSON.stringify(res.orders);
      if (json === lastJson) return; // nothing changed: don't redraw (keeps buttons steady)
      lastJson = json;

      var cols = (CB.steps || []).map(function (st) {
        var list = res.orders.filter(function (o) {
          return o.status === st[0] || (st[0] === 'delivered' && o.status === 'cancelled');
        });
        if (st[0] === 'delivered') list = list.slice(0, 10);
        else list = list.slice().reverse(); // oldest first for active columns
        var cards = list.map(function (o) {
          var n = next[o.status];
          return '<div class="ticket ' + esc(o.status) + '">' +
            '<div class="ticket-top"><b>#' + esc(o.id) + '</b><span class="muted">' + ago(o.created) + '</span></div>' +
            '<div class="ticket-name">' + esc(o.name) + ' <span class="muted">· ' + esc(o.phone) + '</span></div>' +
            '<ul>' + o.items.map(function (i) { return '<li>' + i.qty + ' × ' + esc(i.name) + '</li>'; }).join('') + '</ul>' +
            (o.note ? '<div class="ticket-note">📝 ' + esc(o.note) + '</div>' : '') +
            '<div class="ticket-meta"><b>' + money(o.total) + ' · ' + (o.payment === 'upi' ? 'UPI' : 'Cash') + '</b>' +
            (o.status === 'cancelled' ? '<span class="badge offline">Cancelled</span>' : '') + '</div>' +
            '<div class="ticket-meta"><span class="muted">via</span>' + chip(o.history[0].by, o.history[0].hue) + '</div>' +
            '<div class="ticket-actions">' +
            (n ? '<button class="btn btn-primary btn-sm" data-act="status" data-id="' + esc(o.id) + '" data-status="' + n[0] + '">' + n[1] + ' →</button>' : '<span></span>') +
            (o.status === 'placed' ? '<button class="btn-link danger" data-act="status" data-id="' + esc(o.id) + '" data-status="cancelled">Cancel</button>' : '') +
            '</div></div>';
        }).join('');
        return '<div class="col"><div class="col-head"><span>' + esc(st[1]) + '</span><span class="count">' + list.length + '</span></div>' +
          (cards || '<div class="col-empty">No orders</div>') + '</div>';
      });
      $('#board').innerHTML = cols.join('');
    }

    function loadOrders() {
      api('orders').then(function (res) {
        lastServer = res.served_by;
        renderBoard(res);
      }).catch(function (err) {
        toast(err.message, 'error');
      }).then(function () {
        setTimeout(loadOrders, 4000);
      });
    }

    $('#board').addEventListener('click', function (e) {
      var b = e.target.closest('[data-act=status]');
      if (!b) return;
      if (b.getAttribute('data-status') === 'cancelled' && !confirm('Cancel order #' + b.getAttribute('data-id') + '?')) return;
      b.disabled = true;
      api('order_status', { body: { id: b.getAttribute('data-id'), status: b.getAttribute('data-status') } })
        .then(function (res) {
          toast('#' + res.order.id + ' updated by ' + res.served_by.id);
          lastJson = '';
          return api('orders');
        })
        .then(function (res) { lastServer = res.served_by; renderBoard(res); })
        .catch(function (err) { toast(err.message, 'error'); b.disabled = false; });
    });

    /* menu manager */
    function loadDishes() {
      api('menu').then(function (res) {
        $('#dish-table tbody').innerHTML = res.menu.map(function (d) {
          return '<tr><td><div class="dish-cell">' + thumb(d) + '<div><b>' + esc(d.name) + '</b><br><span class="muted">' + esc(d.category) + '</span></div></div></td>' +
            '<td>' + money(d.price) + '</td>' +
            '<td><button class="pill ' + (d.available ? 'on' : 'off') + '" data-toggle="' + esc(d.id) + '" title="Click to change">' + (d.available ? 'Available' : 'Sold out') + '</button></td>' +
            '<td><button class="btn-link danger" data-delete="' + esc(d.id) + '" data-name="' + esc(d.name) + '">Delete</button></td></tr>';
        }).join('');
      }).catch(function (err) { toast(err.message, 'error'); });
    }

    $('#dish-table').addEventListener('click', function (e) {
      var t = e.target.closest('[data-toggle]');
      var del = e.target.closest('[data-delete]');
      if (t) {
        api('dish_toggle', { body: { id: t.getAttribute('data-toggle') } })
          .then(function (res) { toast(res.dish.name + (res.dish.available ? ' is available' : ' marked sold out')); loadDishes(); })
          .catch(function (err) { toast(err.message, 'error'); });
      } else if (del) {
        if (!confirm('Delete ' + del.getAttribute('data-name') + ' from the menu?')) return;
        api('dish_delete', { body: { id: del.getAttribute('data-delete') } })
          .then(function () { toast('Dish deleted'); loadDishes(); })
          .catch(function (err) { toast(err.message, 'error'); });
      }
    });

    $('#dish-form').addEventListener('submit', function (e) {
      e.preventDefault();
      var f = e.target;
      var btn = f.querySelector('button[type=submit]');
      btn.disabled = true;
      api('dish_add', { body: new FormData(f) }).then(function (res) {
        toast(res.dish.name + ' added (saved by ' + res.served_by.id + ')');
        f.reset();
        loadDishes();
      }).catch(function (err) {
        toast(err.message, 'error');
      }).then(function () { btn.disabled = false; });
    });

    $('#reset-btn').addEventListener('click', function () {
      if (!confirm('Delete ALL orders and uploaded photos, and restore the default menu?')) return;
      api('reset', { body: {} }).then(function () {
        toast('Demo data reset');
        lastJson = '';
        loadDishes();
      }).catch(function (err) { toast(err.message, 'error'); });
    });

    loadOrders();
    loadDishes();
  }

  /* ---------------- page: behind the scenes ---------------- */
  function initInfra() {
    var tally = {};     // id -> {n, hue, az}
    var total = 0;
    var lastStressKey = '';

    function cpuColor(p) { return p >= 80 ? '#dc2626' : p >= 50 ? '#f59e0b' : '#16a34a'; }

    function renderYou(me, sb) {
      var card = $('#you');
      card.style.setProperty('--hue', sb.hue);
      $('#you-id').textContent = me.id;
      $('#you-kv').innerHTML =
        '<div><dt>Availability Zone</dt><dd>' + esc(me.az) + '</dd></div>' +
        '<div><dt>Private IP</dt><dd>' + esc(me.ip) + '</dd></div>' +
        '<div><dt>Instance type</dt><dd>' + esc(me.type) + ' · ' + me.cpus + ' vCPU</dd></div>' +
        '<div><dt>AMI</dt><dd>' + esc(me.ami) + '</dd></div>';
    }

    function renderDots(sb) {
      total++;
      if (!tally[sb.id]) tally[sb.id] = { n: 0, hue: sb.hue, az: sb.az };
      tally[sb.id].n++;
      // append only the newest dot, so earlier dots don't re-animate
      var dots = $('#dots');
      var dot = document.createElement('span');
      dot.style.setProperty('--hue', sb.hue);
      dot.title = sb.id;
      dots.appendChild(dot);
      while (dots.children.length > 40) dots.removeChild(dots.firstChild);
      $('#legend').innerHTML = Object.keys(tally).map(function (id) {
        var t = tally[id];
        var pct = Math.round(100 * t.n / total);
        return '<div class="legend-row">' + chip(id, t.hue, t.az) +
          '<div class="bar" style="--hue:' + t.hue + '"><i style="width:' + pct + '%"></i></div><b>' + pct + '%</b></div>';
      }).join('');
    }

    function renderFleet(nodes, sb) {
      var online = nodes.filter(function (n) { return n.online; }).length;
      $('#fleet-summary').textContent = online + ' online' + (nodes.length > online ? ' · ' + (nodes.length - online) + ' offline' : '');
      if (!nodes.length) { $('#fleet').innerHTML = '<p class="muted">No instances have checked in yet.</p>'; return; }
      $('#fleet').innerHTML = nodes.map(function (n) {
        var cpu = Number(n.cpu || 0);
        var cls = 'node' + (n.online ? '' : ' offline') + (n.id === sb.id ? ' current' : '');
        var badge = !n.online ? '<span class="badge offline">Offline · ' + ago(n.last_seen) + '</span>'
          : n.burning ? '<span class="badge hot">🔥 Load ' + (n.burn_pct || 100) + '%</span>' : '<span class="badge online">● Online</span>';
        return '<article class="' + cls + '" style="--hue:' + n.hue + '">' +
          '<div class="node-head"><span class="node-id">' + esc(n.id) + '</span>' + badge + '</div>' +
          '<dl class="kv"><div><dt>AZ</dt><dd>' + esc(n.az) + '</dd></div><div><dt>Private IP</dt><dd>' + esc(n.ip) + '</dd></div>' +
          '<div><dt>Type</dt><dd>' + esc(n.type) + ' · ' + n.cpus + ' vCPU</dd></div><div><dt>Load avg</dt><dd>' + (n.load == null ? '-' : n.load) + '</dd></div></dl>' +
          '<div class="cpu-row"><span>CPU</span><span>' + (n.online ? cpu.toFixed(0) + '%' : '-') + '</span></div>' +
          '<div class="cpu-bar"><i style="width:' + (n.online ? cpu : 0) + '%;background:' + cpuColor(cpu) + '"></i></div>' +
          '<div class="node-foot"><span>' + Number(n.hits).toLocaleString() + ' requests served</span><span>up ' + duration(n.last_seen - n.started) + '</span></div>' +
          '</article>';
      }).join('');
    }

    function renderStorage(s) {
      $('#storage-body').innerHTML =
        '<div class="storage-label ' + (s.shared ? 'ok' : 'bad') + '">' + (s.shared ? '✓ ' : '⚠ ') + esc(s.label) + '</div>' +
        '<dl class="kv">' +
        '<div><dt>Mounted at</dt><dd>' + esc(s.mount) + '</dd></div>' +
        '<div><dt>Source</dt><dd>' + esc(s.source) + '</dd></div>' +
        '<div><dt>Size reported</dt><dd><span class="big-number">' + esc(s.size) + '</span></dd></div>' +
        '<div><dt>Actually used</dt><dd><span class="big-number">' + esc(s.used) + '</span></dd></div>' +
        '<div><dt>Orders stored</dt><dd>' + s.orders + '</dd></div>' +
        '<div><dt>Dishes · photos</dt><dd>' + s.dishes + ' · ' + s.photos + '</dd></div>' +
        '</dl>' +
        '<p class="hint">' + (s.shared
          ? 'EFS reports a huge size (8 EiB) because it grows automatically. You pay only for what you store.'
          : 'The app is on this server\'s own disk, so other servers can\'t see its orders. Mount EFS on <code>/var/www/html</code>.') +
        ' Shared files: ' + s.files.map(function (f) { return '<code>data/' + esc(f) + '</code>'; }).join(' ') + '</p>';
    }

    function renderRequest(r) {
      $('#request-kv').innerHTML =
        '<div><dt>Your IP (X-Forwarded-For)</dt><dd>' + esc(r.client_ip) + '</dd></div>' +
        '<div><dt>Connection from (REMOTE_ADDR)</dt><dd>' + esc(r.remote_addr) + '</dd></div>' +
        '<div><dt>Through a load balancer?</dt><dd>' + (r.via_lb ? 'Yes ✓' : 'No, direct to the instance') + '</dd></div>' +
        '<div><dt>Host · protocol</dt><dd>' + esc(r.host) + ' · ' + esc(r.proto) + '</dd></div>';
    }

    var stressTab = store.get('cb_stress_tab', 'full');
    var lastMax = 30, lastLevels = [20, 40, 60, 80, 100];

    function plural(n, word) { return n + ' ' + word + (n === 1 ? '' : 's'); }

    function setStressTab(tab) {
      stressTab = tab === 'step' ? 'step' : 'full';
      store.set('cb_stress_tab', stressTab);
      $$('#stress-body [data-tab]').forEach(function (b) {
        var on = b.getAttribute('data-tab') === stressTab;
        b.classList.toggle('active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      $$('#stress-body [data-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== stressTab; });
    }

    function stressForm(isAdmin, max, levels) {
      var fullOpts = [2, 5, 10, 15].filter(function (m) { return m <= max; }).map(function (m) {
        return '<option value="' + m + '"' + (m === 5 ? ' selected' : '') + '>' + m + ' minutes</option>';
      }).join('');
      var stepOpts = [1, 2, 3, 4, 5, 6].filter(function (m) { return m * levels.length <= max; }).map(function (m) {
        return '<option value="' + m + '"' + (m === 3 ? ' selected' : '') + '>' + m + ' min per step · ' + (m * levels.length) + ' min total</option>';
      }).join('');
      var ladder = levels.map(function (l) { return l + '%'; }).join(' → ');
      return '<div class="seg" role="tablist" aria-label="Type of load test">' +
          '<button class="seg-btn" type="button" role="tab" data-tab="full">🔥 Full load</button>' +
          '<button class="seg-btn" type="button" role="tab" data-tab="step">📈 Step load</button></div>' +
        '<div data-pane="full">' +
          '<p>Every vCPU on <b>every</b> instance at 100%, new instances too. Average CPU stays high, so the ASG keeps adding instances up to its maximum. Best with a <b>target tracking</b> policy.</p>' +
          (isAdmin ? '<div class="stress-form"><select id="stress-min" aria-label="Duration">' + fullOpts + '</select>' +
            '<button class="btn btn-primary" id="stress-start" type="button">Start full load</button></div>' : '') +
        '</div>' +
        '<div data-pane="step" hidden>' +
          '<p>The load climbs gradually: <b>' + esc(ladder) + '</b>. Like real traffic, it is <b>shared</b>: every new instance takes its part, so CPU per instance drops after each scale-out. Best with a <b>step scaling</b> policy.</p>' +
          (isAdmin ? (stepOpts
            ? '<div class="stress-form"><select id="step-min" aria-label="Minutes per step">' + stepOpts + '</select>' +
              '<button class="btn btn-primary" id="step-start" type="button">Start step load</button></div>'
            : '<p class="warn">Raise MAX_STRESS_MINUTES in config.php to allow a step test.</p>') : '') +
        '</div>' +
        (isAdmin ? '' : '<p class="warn">Unlock the Kitchen page with the PIN to use this switch.</p>') +
        '<p class="hint">Or generate real traffic from another machine (Apache Bench comes with <code>httpd-tools</code>):</p>' +
        '<div class="cmd">ab -n 50000 -c 200 ' + esc(location.protocol + '//' + location.host) + '/index.php</div>';
    }

    function stressRunning(st, isAdmin) {
      var step = st.mode === 'step';
      return '<div class="stress-active">' + (step ? '📈 Step load is running' : '🔥 Full load on every instance') +
          '<span class="countdown" id="countdown"></span></div>' +
        (step ? '<div id="stress-live"></div>' : '') +
        (isAdmin ? '<div class="stress-form">' +
          (step ? '<button class="btn btn-primary" id="stress-next" type="button">Next step now</button>' : '') +
          '<button class="btn btn-ghost" id="stress-stop" type="button">Stop the test</button></div>' : '') +
        '<p class="hint">Started by ' + esc(st.changed_by || '?') + '. ' + (step
          ? 'Each step lasts ' + plural(st.step_minutes, 'minute') + '. <b>Next step now</b> skips ahead, like a sudden rush of customers.'
          : 'Instances launched by Auto Scaling join in too, until it ends.') +
        ' Watch CloudWatch and the ASG <i>Activity</i> tab.</p>';
    }

    function stepLive(st) {
      var steps = st.levels.map(function (l, i) {
        var cls = i < st.step ? 'done' : i === st.step ? 'current' : '';
        return '<li class="' + cls + '"><b>' + l + '%</b>' +
          '<small>' + (i === st.step ? duration(st.step_ends - nowSec()) : i < st.step ? 'done' : 'next') + '</small></li>';
      }).join('');
      var work = Math.round(st.level * st.base / 10) / 10; // in "instances fully busy"
      return '<ol class="load-steps" aria-label="Load steps">' + steps + '</ol>' +
        '<div class="load-math">' +
          '<div><span>Work</span><b>' + work + '</b><small>instances\' worth (' + st.level + '% of ' + st.base + ')</small></div>' +
          '<i aria-hidden="true">÷</i>' +
          '<div><span>Shared by</span><b>' + st.online + '</b><small>' + (st.online === 1 ? 'instance' : 'instances') + ' online</small></div>' +
          '<i aria-hidden="true">=</i>' +
          '<div class="hot"><span>CPU each</span><b>' + st.per_instance + '%</b><small>' + (st.per_instance >= 100 ? 'overloaded!' : 'per instance') + '</small></div>' +
        '</div>';
    }

    function renderStress(st, isAdmin, max, levels) {
      lastMax = max || lastMax;
      lastLevels = levels && levels.length ? levels : lastLevels;
      var key = st.active + '|' + st.mode + '|' + isAdmin;
      var body = $('#stress-body');
      if (key !== lastStressKey) {
        body.innerHTML = st.active ? stressRunning(st, isAdmin) : stressForm(isAdmin, lastMax, lastLevels);
        if (!st.active) setStressTab(stressTab);
        lastStressKey = key;
      }
      if (st.active) {
        $('#countdown').textContent = duration(st.until - nowSec()) + ' left';
        if (st.mode === 'step' && st.levels) $('#stress-live').innerHTML = stepLive(st);
      }
    }

    $('#stress-body').addEventListener('click', function (e) {
      var tab = e.target.closest('[data-tab]');
      if (tab) { setStressTab(tab.getAttribute('data-tab')); return; }
      var btn = e.target.closest('#stress-start, #step-start, #stress-stop, #stress-next');
      if (!btn) return;
      var action = 'stress', body, msg;
      if (btn.id === 'stress-start') {
        var minutes = Number($('#stress-min').value);
        if (!confirm('Run full CPU load on ALL instances for ' + minutes + ' minutes?')) return;
        body = { mode: 'full', minutes: minutes };
        msg = 'Full load ON: instances pick it up within seconds';
      } else if (btn.id === 'step-start') {
        var per = Number($('#step-min').value);
        if (!confirm('Start the step load test (' + lastLevels.join('% → ') + '%), ' + per + ' minutes per step?')) return;
        body = { mode: 'step', step_minutes: per };
        msg = 'Step load started at ' + lastLevels[0] + '%';
      } else if (btn.id === 'stress-next') {
        action = 'stress_next';
        body = {};
        msg = 'Jumped to the next step';
      } else {
        body = { minutes: 0 };
        msg = 'Load test stopped';
      }
      btn.disabled = true;
      api(action, { body: body }).then(function (res) {
        toast(msg);
        lastStressKey = '';
        renderStress(res.stress, true, lastMax, lastLevels);
      }).catch(function (err) { toast(err.message, 'error'); btn.disabled = false; });
    });

    function poll() {
      api('cluster').then(function (res) {
        var sb = res.served_by;
        renderYou(res.me, sb);
        renderDots(sb);
        renderFleet(res.nodes, sb);
        renderStress(res.stress, res.is_admin, res.max_stress, res.step_levels);
        renderStorage(res.storage);
        renderRequest(res.request);
      }).catch(function (err) {
        toast('Could not reach the server: ' + err.message, 'error');
      }).then(function () {
        setTimeout(poll, 2000);
      });
    }
    poll();
  }

  /* ---------------- boot ---------------- */
  renderCartBadges();
  var pages = { menu: initMenu, cart: initCart, track: initTrack, kitchen: initKitchen, infra: initInfra };
  var page = document.body.getAttribute('data-page');
  if (pages[page]) pages[page]();
})();
