/*
 * Admin dashboard: the order buttons (Pending Orders pane + Recent Orders table).
 *
 * - One handler for every order button, so the same order shows the same state everywhere on the page.
 * - Each request carries the status the row is showing ("from"). If the order moved on in the meantime
 *   (double click, a second tab, another admin), the server changes nothing and sends the real state back;
 *   the row is redrawn instead of the order being pushed one step too far.
 * - While one order's request is running, all of that order's buttons are locked.
 * - The next step comes from the server (App\Support\OrderPayment::NEXT), never from this file.
 * - New orders: public/js/admin-order-alerts.js fires "admin:orders-pulse"; the pending list then reloads itself.
 */
(function () {
    'use strict';

    var cfg = document.getElementById('dashOrdersCfg');
    if (!cfg) return;

    var busy = {};
    var lastCount = parseInt(cfg.dataset.count || '0', 10) || 0;
    var listBox = function () { return document.getElementById('pendingOrdersListContainer'); };

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    function toast(msg, type) {
        if (typeof window.showDashboardToast === 'function') window.showDashboardToast(msg, type || 'success');
    }

    function each(sel, fn) { Array.prototype.forEach.call(document.querySelectorAll(sel), fn); }

    function lock(id, on, btn) {
        each('[data-dash-order="' + id + '"] .dord-btn', function (b) {
            if (b.tagName === 'BUTTON') b.disabled = on;
            b.classList.toggle('is-locked', on);
        });
        if (btn) {
            if (on) {
                btn.dataset.html = btn.innerHTML;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>';
                btn.disabled = true;
            } else if (btn.dataset.html !== undefined) {
                btn.innerHTML = btn.dataset.html;
                delete btn.dataset.html;
                btn.disabled = false;
            }
        }
    }

    function emptyCheck() {
        var box = listBox();
        if (box && !box.querySelector('.pending-row-item')) {
            box.innerHTML = '<div class="p-4 text-center text-muted bg-white rounded-3 border">কোনো অপেক্ষমাণ অর্ডার নেই।</div>';
        }
    }

    function fadeOut(el) {
        el.classList.add('dord-out');
        setTimeout(function () { el.remove(); emptyCheck(); }, 320);
    }

    function flash(el) {
        el.classList.remove('dord-flash');
        void el.offsetWidth; // restart the animation
        el.classList.add('dord-flash');
    }

    /* Redraw one order everywhere on the page from the server's answer. */
    function apply(st) {
        if (!st || st.id === undefined) return;
        var id = String(st.id);

        if (st.gone) {
            each('[data-dord-row="' + id + '"], [data-dord-recent="' + id + '"]', fadeOut);
            return;
        }

        each('[data-dord-chip="' + id + '"]', function (chip) {
            chip.textContent = st.word;
            chip.dataset.tone = st.tone;
        });

        each('[data-dash-order="' + id + '"]', function (g) {
            g.dataset.status = st.status;
            var next = g.querySelector('[data-act="process"]');
            if (next) {
                next.hidden = !st.next;
                next.dataset.to = st.next ? st.next.status : '';
                var label = next.querySelector('span') || next;
                if (st.next) {
                    // the button may be showing a spinner right now: write the label into the saved copy too
                    if (next.dataset.html !== undefined) {
                        var tmp = document.createElement('div');
                        tmp.innerHTML = next.dataset.html;
                        var s = tmp.querySelector('span');
                        if (s) s.textContent = st.next.label;
                        next.dataset.html = tmp.innerHTML;
                    } else {
                        label.textContent = st.next.label;
                    }
                }
            }
            var stop = g.querySelector('[data-act="reject"]');
            if (stop) stop.hidden = !st.open;
        });

        // A finished or cancelled order has nothing left to do in the pending pane.
        if (!st.open) {
            each('[data-dord-row="' + id + '"]', fadeOut);
        }
        each('[data-dord-row="' + id + '"], [data-dord-recent="' + id + '"]', flash);
    }

    function run(id, action, reason, btn) {
        id = String(id);
        if (busy[id]) return;

        var group = document.querySelector('[data-dash-order="' + id + '"]');
        var no = group ? group.dataset.no : id;
        if (action === 'delete' && !window.confirm('অর্ডার #' + no + ' স্থায়ীভাবে মুছে ফেলবেন?\nএর রয়্যালটি, পেমেন্ট ও কুরিয়ারের রেকর্ডও মুছে যাবে। এটি আর ফেরানো যাবে না।')) {
            return;
        }

        busy[id] = true;
        lock(id, true, btn);

        fetch(cfg.dataset.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ type: 'order', id: id, action: action, reason: typeof reason === 'string' ? reason : '', from: group ? group.dataset.status : '' })
        })
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) { return { code: r.status, d: d || {} }; });
            })
            .then(function (res) {
                var d = res.d;
                lock(id, false, btn);
                if (d.order) apply(d.order);
                if (d.success) {
                    toast(d.message || 'সম্পন্ন হয়েছে।', 'success');
                    if (d.newAlerts && typeof window.updateDashboardAlertCounts === 'function') {
                        window.updateDashboardAlertCounts(d.newAlerts);
                        lastCount = d.newAlerts.orders || 0;
                    }
                } else if (res.code === 419) {
                    toast('সেশনের মেয়াদ শেষ — পাতাটি রিফ্রেশ করে আবার চেষ্টা করুন।', 'warning');
                } else if (res.code === 409) {
                    toast(d.message || 'অর্ডারটি এর মধ্যে বদলে গেছে।', 'warning');
                } else {
                    toast(d.message || 'কাজটি করা যায়নি।', 'danger');
                }
            })
            .catch(function () {
                lock(id, false, btn);
                toast('সার্ভারের সাথে যোগাযোগ হয়নি। ইন্টারনেট দেখে আবার চেষ্টা করুন।', 'danger');
            })
            .then(function () { busy[id] = false; });
    }

    /* Swap the pending list for fresh rows (from the pending-data endpoint). */
    function fill(html) {
        var box = listBox();
        if (!box || typeof html !== 'string') return;
        var before = {};
        each('#pendingOrdersListContainer [data-dord-row]', function (r) { before[r.dataset.dordRow] = true; });
        box.innerHTML = html;
        each('#pendingOrdersListContainer [data-dord-row]', function (r) {
            if (!before[r.dataset.dordRow]) r.classList.add('dord-new');
        });
        keepHolds();
    }

    var refreshing = false;
    function refresh() {
        if (refreshing) return;
        refreshing = true;
        fetch(cfg.dataset.pending, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d || !d.success) return;
                if (d.alerts && typeof window.updateDashboardAlertCounts === 'function') window.updateDashboardAlertCounts(d.alerts);
                if (d.orders_html != null) fill(d.orders_html);
                if (d.alerts) lastCount = d.alerts.orders || 0;
            })
            .catch(function () {})
            .then(function () { refreshing = false; });
    }

    /*
     * A step forward waits a few seconds before it is sent, and the same button takes it back meanwhile.
     * (Once sent, the customer gets an SMS, so it cannot be quietly undone afterwards.)
     */
    var WAIT = 5000;
    var held = {};

    function stepButtons(id, fn) { each('[data-dash-order="' + id + '"] [data-act="process"]', fn); }

    function paintHold(id) {
        var h = held[id];
        var left = Math.max(0, h.until - Date.now());
        var secs = Math.max(1, Math.ceil(left / 1000));
        stepButtons(id, function (b) {
            var g = b.closest('[data-dash-order]');
            if (!b.classList.contains('is-holding')) {
                b.dataset.keep = b.innerHTML;
                b.style.minWidth = b.offsetWidth + 'px';   // the second press lands on the same spot
                b.classList.add('is-holding');
                b.style.setProperty('--hold', left + 'ms');
                b.setAttribute('aria-label', 'ফেরান: অর্ডার #' + g.dataset.no);
                b.innerHTML = '<i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>ফেরান</span><b class="dord-secs" aria-hidden="true"></b>';
                each('[data-dash-order="' + id + '"] [data-act="reject"], [data-dash-order="' + id + '"] [data-act="delete"]', function (o) { o.disabled = true; });
            }
            b.querySelector('.dord-secs').textContent = window.bnNum ? window.bnNum(secs) : secs;
        });
    }

    function endHold(id) {
        var h = held[id];
        if (!h) return;
        clearInterval(h.tick);
        clearTimeout(h.end);
        delete held[id];
        stepButtons(id, function (b) {
            if (!b.classList.contains('is-holding')) return;
            b.innerHTML = b.dataset.keep;
            delete b.dataset.keep;
            b.classList.remove('is-holding');
            b.style.minWidth = '';
            b.removeAttribute('aria-label');
        });
        each('[data-dash-order="' + id + '"] [data-act="reject"], [data-dash-order="' + id + '"] [data-act="delete"]', function (o) { o.disabled = false; });
    }

    function startHold(id) {
        var g = document.querySelector('[data-dash-order="' + id + '"]');
        held[id] = {
            from: g.dataset.status,
            since: Date.now(),
            until: Date.now() + WAIT,
            tick: setInterval(function () { paintHold(id); }, 250),
            end: setTimeout(function () {
                endHold(id);
                run(id, 'process', '', document.querySelector('[data-dash-order="' + id + '"] [data-act="process"]'));
            }, WAIT)
        };
        paintHold(id);
        say('অর্ডার #' + g.dataset.no + ' ৫ সেকেন্ড পরে এগোবে। একই বোতামে আবার চাপলে থামবে।');
    }

    /* For screen readers: said once, not every second. */
    function say(text) {
        var box = document.getElementById('dordSay');
        if (!box) {
            box = document.createElement('div');
            box.id = 'dordSay';
            box.className = 'visually-hidden';
            box.setAttribute('role', 'status');
            (document.querySelector('.modal.show') || document.body).appendChild(box);
        }
        box.textContent = text;
    }

    /* The list was redrawn: keep the countdown on the new row, or drop it if the order has moved or gone. */
    function keepHolds() {
        Object.keys(held).forEach(function (id) {
            var g = document.querySelector('[data-dash-order="' + id + '"]');
            var moved = false;
            each('[data-dash-order="' + id + '"]', function (x) { if (x.dataset.status !== held[id].from) moved = true; });
            if (!g || moved) endHold(id); else paintHold(id);
        });
    }

    // Leaving the page counts as "yes": what was pressed is sent at once instead of being lost.
    window.addEventListener('pagehide', function () {
        Object.keys(held).forEach(function (id) {
            var from = held[id].from;
            endHold(id);
            fetch(cfg.dataset.url, {
                method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ type: 'order', id: id, action: 'process', reason: '', from: from })
            }).catch(function () {});
        });
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) refresh(); });

    // Clicks (event delegation: works for rows added later too)
    document.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-dash-order] [data-act]') : null;
        if (!b || b.disabled) return;
        e.preventDefault();
        var g = b.closest('[data-dash-order]');
        var id = g.dataset.dashOrder;
        if (busy[id]) return;
        if (b.dataset.act === 'reject' && typeof window.promptRejectReason === 'function') {
            window.promptRejectReason('order', id, 'অর্ডার #' + g.dataset.no);
            return;
        }
        if (b.dataset.act === 'process') {
            if (!held[id]) startHold(id);
            else if (Date.now() - held[id].since > 600) {   // a double click is not a change of mind
                endHold(id);
                say('থামানো হয়েছে।');
                toast('অর্ডার #' + g.dataset.no + ' আগের মতোই আছে।', 'success');
            }
            return;
        }
        run(id, b.dataset.act, '', b);
    });

    // New orders (or orders handled in another tab): reload the list without a page refresh.
    document.addEventListener('admin:orders-pulse', function (e) {
        var d = e.detail || {};
        var changed = (d['new'] && d['new'].length) || (typeof d.pending === 'number' && d.pending !== lastCount);
        if (changed) refresh();
    });

    window.DashOrders = { run: run, apply: apply, fill: fill, refresh: refresh };
})();
