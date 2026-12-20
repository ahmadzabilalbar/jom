// Trip page: draws every section from TRIP (sent by trip.php) and edits through data.php.
(function () {
  var el = Jom.el;
  var CAN_EDIT = ROLE === 'owner' || ROLE === 'editor';
  var IS_OWNER = ROLE === 'owner';
  var KNOWN = ROLE !== null;                 // on the trip's list: sees phones / payment
  var SLUG = TRIP.slug;

  // ---------- small helpers ----------
  function parseDay(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
    return m ? new Date(+m[1], m[2] - 1, +m[3]) : null;
  }
  function fmtDay(s, withYear) {
    var d = parseDay(s);
    if (!d) return '';
    var o = { weekday: 'short', day: 'numeric', month: 'short' };
    if (withYear) o.year = 'numeric';
    return d.toLocaleDateString('en-GB', o);
  }
  function dateRange(a, b) {
    if (!a) return '';
    if (!b || b === a) return fmtDay(a, true);
    var da = parseDay(a), db = parseDay(b);
    var sameY = da.getFullYear() === db.getFullYear();
    return da.toLocaleDateString('en-GB', sameY ? { day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short', year: 'numeric' }) +
      ' – ' + db.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  }
  function daysBetween(a, b) { return Math.round((parseDay(b) - parseDay(a)) / 86400000); }
  function todayStr() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }
  // "7:30 am", "07.30", "1930", "2pm" -> minutes; unknown -> null
  function timeMinutes(t) {
    var m = /(\d{1,2})(?:[:.]?(\d{2}))?\s*(am|pm|a\.m\.|p\.m\.)?/i.exec(t || '');
    if (!m) return null;
    var h = +m[1], min = +(m[2] || 0), ap = (m[3] || '').charAt(0).toLowerCase();
    if (h > 24 || min > 59) return null;
    if (ap === 'p' && h < 12) h += 12;
    if (ap === 'a' && h === 12) h = 0;
    return h * 60 + min;
  }
  function money(n) {
    var c = TRIP.currency || '';
    return (c ? c + ' ' : '') + Number(n || 0).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function noteLines(s) {
    return (s || '').split('\n').map(function (x) { return x.replace(/^\s*[-•*]\s*/, '').trim(); }).filter(Boolean);
  }
  function byStatus(s) { return TRIP.members.filter(function (m) { return (m.status || 'going') === s; }); }
  function iconBtn(title, path, onclick) {
    var b = el('button', { type: 'button', class: 'ico ed', title: title, 'aria-label': title, onclick: onclick });
    b.innerHTML = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
    return b;
  }
  var PENCIL = '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>';
  function editBtn(coll, item, label) {
    return iconBtn('Edit ' + label, PENCIL, function () { openForm(coll, item); });
  }
  function clear(node) { while (node.firstChild) node.removeChild(node.firstChild); return node; }
  function $(id) { return document.getElementById(id); }

  // ---------- header ----------
  function renderHero() {
    var t = TRIP, hero = $('hero');
    document.title = t.title + ' · ' + document.title.split(' · ').pop();
    $('tTitle').textContent = t.title;
    $('tTagline').textContent = t.tagline || '';
    $('tTagline').hidden = !t.tagline;
    if (t.cover) {
      hero.classList.add('has-img');
      hero.style.setProperty('--hero-img', 'url(' + JSON.stringify(t.cover) + ')');
    } else {
      hero.classList.remove('has-img');
      hero.style.removeProperty('--hero-img');
    }
    var k = clear($('kicker'));
    var labels = { public: 'Public', unlisted: 'Anyone with the link', private: 'Private' };
    k.appendChild(el('span', { class: 'pill vis', text: labels[t.visibility] || t.visibility }));
    if (t.start) {
      var end = t.end || t.start, today = todayStr(), txt;
      if (end < today) txt = 'Done';
      else if (t.start <= today) txt = 'Happening now';
      else { var n = daysBetween(today, t.start); txt = n === 1 ? 'Tomorrow' : 'In ' + n + ' days'; }
      k.appendChild(el('span', { class: 'pill vis', text: txt }));
    }
    var meta = clear($('tMeta'));
    [['Dates', dateRange(t.start, t.end) + (t.start && t.end && t.end !== t.start ? ' (' + (daysBetween(t.start, t.end) + 1) + ' days)' : '')],
      ['Destination', t.destination], ['Meet', t.meet], ['Contact', t.contact]].forEach(function (p) {
      if (p[1]) meta.appendChild(el('span', null, [el('b', { text: p[0] }), p[1]]));
    });
    meta.hidden = !meta.firstChild;
  }

  // ---------- overview ----------
  function renderOverview() {
    var b = clear($('ovBody')), t = TRIP;
    var notes = noteLines(t.notes);
    if (t.summary) b.appendChild(el('p', { class: 'prose', text: t.summary }));
    if (notes.length) b.appendChild(el('ul', { class: 'notes' }, notes.map(function (n) { return el('li', { text: n }); })));
    if (!t.summary && !notes.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Add dates, destination, meeting point and notes with “Edit details”.' : 'No details yet.' }));
    }
    b.appendChild(el('p', { class: 'hint', style: 'margin:16px 0 0' , text: 'Organised by ' + (t.owner_name || t.owner) + '.' }));
  }

  // ---------- tentative ----------
  function renderPlan() {
    var b = clear($('planBody'));
    var items = TRIP.plan.map(function (p, i) { return [p, i]; });
    $('planCount').textContent = items.length ? '(' + items.length + ')' : '';
    if (!items.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'No activities yet. Add the first one with “+ Activity”.' : 'The tentative has not been set yet.' }));
      return;
    }
    items.sort(function (a, c) {
      var da = a[0].day || '9999', dc = c[0].day || '9999';
      if (da !== dc) return da < dc ? -1 : 1;
      var ta = timeMinutes(a[0].time), tc = timeMinutes(c[0].time);
      if (ta !== null && tc !== null && ta !== tc) return ta - tc;
      if ((ta === null) !== (tc === null)) return ta === null ? 1 : -1;
      return a[1] - c[1];
    });
    var groups = [];
    items.forEach(function (x) {
      var g = groups[groups.length - 1];
      if (!g || g.day !== (x[0].day || '')) groups.push(g = { day: x[0].day || '', rows: [] });
      g.rows.push(x[0]);
    });
    groups.forEach(function (g) {
      var head;
      if (!g.day) head = el('h3', null, ['Unscheduled']);
      else {
        var n = TRIP.start ? daysBetween(TRIP.start, g.day) + 1 : 0;
        head = n >= 1 ? el('h3', null, ['Day ' + n, el('small', { text: fmtDay(g.day, true) })]) : el('h3', null, [fmtDay(g.day, true)]);
      }
      var tb = el('tbody');
      g.rows.forEach(function (p) {
        var sub = [p.where, p.note].filter(Boolean);
        tb.appendChild(el('tr', null, [
          el('td', { class: 't', text: p.time || '' }),
          el('td', null, [p.what].concat(sub.map(function (s) { return el('span', { class: 'sub', text: s }); }))),
          el('td', { class: 'act' }, [editBtn('plan', p, p.what)])
        ]));
      });
      b.appendChild(el('div', { class: 'day' }, [head, el('table', null, [tb])]));
    });
  }

  // ---------- members ----------
  var STATUS = { going: 'Going', maybe: 'Maybe', out: 'Not going' };
  function renderMembers() {
    var going = byStatus('going'), maybe = byStatus('maybe'), out = byStatus('out');
    $('memCount').textContent = TRIP.members.length ? '(' + going.length + ' going)' : '';
    var st = clear($('memStats'));
    if (TRIP.members.length) {
      [['going', 'Going', going.length], ['maybe', 'Maybe', maybe.length], ['out', 'Not going', out.length]].forEach(function (s) {
        st.appendChild(el('div', { class: 'stat ' + s[0] }, [el('small', { text: s[1] }), el('b', { text: String(s[2]) })]));
      });
      if (KNOWN) {
        var paid = going.filter(function (m) { return m.paid; }).length;
        st.appendChild(el('div', { class: 'stat money' }, [el('small', { text: 'Paid' }), el('b', { text: paid + ' / ' + going.length })]));
      }
    }
    st.hidden = !TRIP.members.length;
    renderJoin();

    var b = clear($('memBody'));
    if (!TRIP.members.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'No members yet. Add people with “+ Member”.' : 'Nobody has been added yet.' }));
      return;
    }
    var head = [el('th', { class: 'n', text: '#' }), el('th', { text: 'Name' }), el('th', { class: 'hide-sm', text: 'Ride / seat' }), el('th', { text: 'Status' })];
    if (KNOWN) head.push(el('th', { text: 'Paid' }));
    head.push(el('th', { class: 'act' }));
    var tb = el('tbody');
    var n = 0;
    going.concat(maybe, out).forEach(function (m) {
      var nameCell = [el('span', { class: 'nm', text: m.name })];
      if (m.role) nameCell.push(el('span', { class: 'tag', text: m.role }));
      if (m.self && CAN_EDIT) nameCell.push(el('span', { class: 'tag new', title: 'Added themselves through the sign-up form', text: 'signed up' }));
      if (m.ride) nameCell.push(el('span', { class: 'sub show-sm', text: m.ride }));
      if (KNOWN && m.phone) nameCell.push(el('span', { class: 'sub' }, [el('a', { href: 'tel:' + m.phone.replace(/[^+0-9]/g, ''), text: m.phone })]));
      if (KNOWN && m.note) nameCell.push(el('span', { class: 'sub', text: m.note }));
      var row = [
        el('td', { class: 'n', text: m.status === 'out' ? '' : String(++n) }),
        el('td', null, nameCell),
        el('td', { class: 'hide-sm', text: m.ride || '' }),
        el('td', null, [el('span', { class: 'pill ' + (m.status || 'going'), text: STATUS[m.status || 'going'] })])
      ];
      if (KNOWN) {
        var cb = el('input', { type: 'checkbox', 'aria-label': m.name + ' has paid', checked: !!m.paid, disabled: !CAN_EDIT, style: 'width:19px;height:19px;accent-color:var(--ok)' });
        cb.checked = !!m.paid;
        cb.addEventListener('change', function () { quickSave('members', m, { paid: cb.checked }, cb); });
        row.push(el('td', null, [cb]));
      }
      row.push(el('td', { class: 'act' }, [editBtn('members', m, m.name)]));
      tb.appendChild(el('tr', { class: m.status === 'out' ? 'is-out' : null }, row));
    });
    b.appendChild(el('table', null, [el('thead', null, [el('tr', null, head)]), tb]));
  }

  // Sign-up form for visitors (when the owner turned it on).
  function renderJoin() {
    var box = clear($('joinBox'));
    if (!TRIP.joinable || CAN_EDIT) return;
    var mine = localStorage.getItem('jom-joined-' + SLUG);
    if (mine) {
      box.appendChild(el('p', { class: 'hint', text: 'You signed up as ' + mine + '. To change it, contact the organiser.' }));
      return;
    }
    var f = el('form', { class: 'inline-form', style: 'margin:0 0 20px;padding:16px;background:var(--soft);border:1px solid var(--line);border-radius:8px' }, [
      el('label', { class: 'f', style: 'margin:0' }, [el('span', { text: 'Your name' }), el('input', { type: 'text', name: 'name', maxlength: '80', required: true, value: ME ? ME.name : '' })]),
      el('label', { class: 'f', style: 'margin:0' }, [el('span', { text: 'Phone (optional)' }), el('input', { type: 'tel', name: 'phone', maxlength: '30', autocomplete: 'tel' })]),
      el('label', { class: 'f', style: 'margin:0;flex-basis:120px' }, [el('span', { text: 'Coming?' }), el('select', { name: 'status' }, [el('option', { value: 'going', text: 'Going' }), el('option', { value: 'maybe', text: 'Maybe' })])]),
      el('button', { class: 'btn', type: 'submit', text: 'Join trip' })
    ]);
    f.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      var btn = f.querySelector('button');
      btn.disabled = true;
      try {
        var name = f.elements.name.value.trim();
        var r = await Jom.api({ action: 'join', t: SLUG, name: name, phone: f.elements.phone.value, status: f.elements.status.value });
        localStorage.setItem('jom-joined-' + SLUG, name);
        apply(r);
        Jom.toast('You are on the list.');
      } catch (e) { Jom.toast(e.message, true); btn.disabled = false; }
    });
    box.appendChild(el('p', { class: 'hint', text: 'Joining this trip? Add your name. Only the organisers see your phone number.' }));
    box.appendChild(f);
  }

  // ---------- what to bring ----------
  var TICK_KEY = 'jom-ticks-' + SLUG;
  function ticks() { try { return JSON.parse(localStorage.getItem(TICK_KEY)) || {}; } catch (e) { return {}; } }
  function renderGear() {
    var b = clear($('gearBody'));
    var group = TRIP.gear.filter(function (g) { return g.kind !== 'personal'; });
    var personal = TRIP.gear.filter(function (g) { return g.kind === 'personal'; });
    var packed = group.filter(function (g) { return g.packed; }).length;
    $('gearCount').textContent = TRIP.gear.length ? '(' + TRIP.gear.length + ')' : '';
    if (!TRIP.gear.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Nothing listed yet. Add shared gear (tent, stove, first-aid kit) or personal items everyone should bring.' : 'The bring list is empty.' }));
      return;
    }
    function list(items, isGroup) {
      var my = ticks();
      if (!items.length) return el('ul', { class: 'checks' }, [el('li', null, [el('p', { class: 'empty', text: 'Nothing here yet.' })])]);
      return el('ul', { class: 'checks' }, items.map(function (g) {
        var on = isGroup ? !!g.packed : !!my[g.id];
        var cb = el('input', { type: 'checkbox', disabled: isGroup && !CAN_EDIT });
        cb.checked = on;
        cb.addEventListener('change', function () {
          if (isGroup) return quickSave('gear', g, { packed: cb.checked }, cb);
          var t = ticks();
          if (cb.checked) t[g.id] = 1; else delete t[g.id];
          localStorage.setItem(TICK_KEY, JSON.stringify(t));
          renderGear();
        });
        var txt = [el('span', { class: 'item', text: g.item }), g.qty ? el('span', { class: 'q', text: ' × ' + g.qty }) : null];
        if (isGroup) txt.push(el('span', { class: 'sub', text: g.who ? 'Brought by ' + g.who : 'Not assigned yet' }));
        if (g.note) txt.push(el('span', { class: 'sub', text: g.note }));
        return el('li', { class: on ? 'done' : null }, [el('label', null, [cb, el('span', { class: 'txt' }, txt)]), editBtn('gear', g, g.item)]);
      }));
    }
    var myN = personal.filter(function (g) { return ticks()[g.id]; }).length;
    if (group.length) {
      b.appendChild(el('div', { class: 'bar', title: packed + ' of ' + group.length + ' shared items packed' }, [el('i', { style: 'width:' + Math.round(packed / group.length * 100) + '%' })]));
    }
    b.appendChild(el('div', { class: 'cols' }, [
      el('div', { class: 'box' }, [el('h3', null, ['Shared gear', el('span', { class: 'count', text: packed + ' / ' + group.length + ' packed' })]), list(group, true)]),
      el('div', { class: 'box' }, [el('h3', null, ['Everyone brings', el('span', { class: 'count', text: personal.length ? myN + ' / ' + personal.length + ' ticked' : '' })]), list(personal, false),
        personal.length ? el('p', { class: 'hint', style: 'margin:0;padding:0 16px 12px', text: 'Your ticks are saved on this device only.' }) : null])
    ]));
  }

  // ---------- budget ----------
  function renderBudget() {
    var going = byStatus('going').length;
    var shared = 0, each = 0;
    TRIP.budget.forEach(function (c) { if (c.per === 'person') each += +c.amount || 0; else shared += +c.amount || 0; });
    var perHead = going ? shared / going + each : null;
    var total = shared + each * going;
    $('budCount').textContent = '';
    var st = clear($('budStats'));
    st.hidden = !TRIP.budget.length;
    if (TRIP.budget.length) {
      st.appendChild(el('div', { class: 'stat money' }, [el('small', { text: 'Total' }), el('b', { text: money(total) })]));
      st.appendChild(el('div', { class: 'stat going' }, [el('small', { text: 'Per person' }), el('b', { text: perHead === null ? '—' : money(perHead) }),
        el('span', { class: 'sub', style: 'display:block;color:var(--muted);font-size:.88rem', text: going ? 'split between ' + going + ' going' : 'nobody marked going yet' })]));
    }
    var b = clear($('budBody'));
    if (!TRIP.budget.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'No costs yet. Add transport, food, entry fees… Costs can be for the whole group or per person.' : 'No budget yet.' }));
      return;
    }
    var tb = el('tbody');
    TRIP.budget.forEach(function (c) {
      var sub = [c.paid_by ? 'Paid by ' + c.paid_by : '', c.note].filter(Boolean);
      tb.appendChild(el('tr', null, [
        el('td', null, [c.item].concat(sub.map(function (s) { return el('span', { class: 'sub', text: s }); }))),
        el('td', { class: 'hide-sm', text: c.per === 'person' ? 'Per person' : 'Whole group' }),
        el('td', { class: 'num', text: money(c.amount) + (c.per === 'person' ? ' pp' : '') }),
        el('td', { class: 'act' }, [editBtn('budget', c, c.item)])
      ]));
    });
    b.appendChild(el('table', null, [el('thead', null, [el('tr', null, [el('th', { text: 'Item' }), el('th', { class: 'hide-sm', text: 'Split' }), el('th', { class: 'num', text: 'Amount' }), el('th', { class: 'act' })])]), tb]));
  }

  function render() {
    renderHero(); renderOverview(); renderPlan(); renderMembers(); renderGear(); renderBudget();
    document.querySelectorAll('.owner-only').forEach(function (x) { x.hidden = !IS_OWNER; });
  }
  function apply(r) {
    if (r.trip) TRIP = r.trip;
    render();
  }

  // ---------- saving ----------
  async function quickSave(coll, item, data, input) {
    input.disabled = true;
    try { apply(await Jom.api({ action: 'save', t: SLUG, coll: coll, id: item.id, data: data })); }
    catch (e) { Jom.toast(e.message, true); render(); }
  }

  // ---------- edit dialog ----------
  // Field: [key, label, type, extra]; type: text|textarea|date|number|url|tel|select|check
  function memberNames() { return TRIP.members.filter(function (m) { return m.status !== 'out'; }).map(function (m) { return m.name; }); }
  var FORMS = {
    trip: { title: 'Trip details', fields: function () {
      var f = [
        ['title', 'Trip name', 'text', { req: true, max: 100 }],
        ['tagline', 'One-line description', 'text', { max: 160, ph: 'e.g. 3D2N camping by the waterfall' }],
        ['destination', 'Destination', 'text', { max: 120 }],
        [['start', 'Start date', 'date'], ['end', 'End date', 'date', { help: 'Leave empty for a day trip.' }]],
        ['meet', 'Meeting point and time', 'text', { max: 160, ph: 'e.g. Main gate, 6:30 am' }],
        ['contact', 'Organiser contact', 'text', { max: 160, ph: 'e.g. Ali 012-345 6789' }],
        ['summary', 'About this trip', 'textarea', { max: 1500 }],
        ['notes', 'Important notes', 'textarea', { max: 3000, help: 'One per line. Shown as a list.' }],
        [['cover', 'Cover photo link', 'url', { help: 'Optional. A link to an image (https://…).' }], ['currency', 'Currency', 'text', { max: 6 }]]
      ];
      if (IS_OWNER) {
        f.push(['visibility', 'Who can see this trip', 'select', { opts: [['private', 'Private: only people I add (they sign in)'], ['unlisted', 'Anyone with the link (not listed)'], ['public', 'Public: listed on the home page']] }]);
        f.push(['joinable', 'Let visitors add themselves to the member list', 'check', { help: 'Shows a “Join trip” form to anyone who can see the trip.' }]);
      }
      return f;
    } },
    plan: { title: 'Activity', fields: function () { return [
      [['day', 'Day', 'date', { help: dayHelp() }], ['time', 'Time', 'text', { max: 30, ph: 'e.g. 7:30 am' }]],
      ['what', 'Activity', 'text', { req: true, max: 200 }],
      ['where', 'Place', 'text', { max: 120 }],
      ['note', 'Note', 'textarea', { max: 500 }]
    ]; } },
    members: { title: 'Member', fields: function () { return [
      ['name', 'Name', 'text', { req: true, max: 80 }],
      [['phone', 'Phone', 'tel', { max: 30, help: 'Only people on the trip list see it.' }], ['role', 'Role', 'text', { max: 40, ph: 'e.g. Leader, Driver, Medic', list: ['Leader', 'Assistant leader', 'Driver', 'Medic', 'Treasurer', 'Cook', 'Photographer', 'Sweeper'] }]],
      [['status', 'Status', 'select', { opts: [['going', 'Going'], ['maybe', 'Maybe'], ['out', 'Not going']] }], ['ride', 'Ride / seat', 'text', { max: 60, ph: 'e.g. Car 1 (Ali)' }]],
      ['paid', 'Paid', 'check'],
      ['note', 'Note', 'textarea', { max: 300, help: 'e.g. allergies, arrives late. Only people on the trip list see it.' }]
    ]; } },
    gear: { title: 'Item to bring', fields: function () { return [
      [['item', 'Item', 'text', { req: true, max: 80 }], ['qty', 'Quantity', 'text', { max: 20, ph: 'e.g. 2, 5 L' }]],
      ['kind', 'Type', 'select', { opts: [['group', 'Shared gear: one person brings it for the group'], ['personal', 'Everyone brings their own']] }],
      ['who', 'Brought by', 'text', { max: 80, list: memberNames(), help: 'For shared gear.' }],
      ['packed', 'Packed / ready', 'check'],
      ['note', 'Note', 'text', { max: 200 }]
    ]; } },
    budget: { title: 'Cost', fields: function () { return [
      ['item', 'Item', 'text', { req: true, max: 80, ph: 'e.g. Van rental, Park entry' }],
      [['amount', 'Amount (' + (TRIP.currency || '') + ')', 'number', {}], ['per', 'Split', 'select', { opts: [['total', 'For the whole group'], ['person', 'Per person']] }]],
      ['paid_by', 'Paid by', 'text', { max: 80, list: memberNames() }],
      ['note', 'Note', 'text', { max: 200 }]
    ]; } }
  };
  function dayHelp() { return TRIP.start ? 'Trip starts ' + fmtDay(TRIP.start, true) + '.' : ''; }

  var dlg = $('dlg'), dlgForm = dlg.querySelector('form'), current = null;
  function field(def, item) {
    var k = def[0], label = def[1], type = def[2], o = def[3] || {}, v = item[k];
    if (type === 'check') {
      var c = el('input', { type: 'checkbox', name: k });
      c.checked = !!v;
      return el('label', { class: 'chk' }, [c, el('span', null, [label, o.help ? el('small', { text: o.help }) : null])]);
    }
    var input;
    if (type === 'textarea') input = el('textarea', { name: k, maxlength: o.max });
    else if (type === 'select') input = el('select', { name: k }, o.opts.map(function (p) { return el('option', { value: p[0], text: p[1] }); }));
    else input = el('input', { type: type, name: k, maxlength: o.max, placeholder: o.ph, step: type === 'number' ? '0.01' : null, min: type === 'number' ? '0' : null, inputmode: type === 'number' ? 'decimal' : null });
    if (o.req) input.required = true;
    if (o.list && o.list.length) {
      var id = 'dl-' + k;
      input.setAttribute('list', id);
      input.autocomplete = 'off';
      var dl = el('datalist', { id: id }, o.list.map(function (x) { return el('option', { value: x }); }));
      return el('label', { class: 'f' }, [el('span', { text: label }), input, dl, o.help ? el('small', { text: o.help }) : null]);
    }
    input.value = v == null ? (type === 'select' ? o.opts[0][0] : '') : v;
    return el('label', { class: 'f' }, [el('span', { text: label }), input, o.help ? el('small', { text: o.help }) : null]);
  }
  function fieldWithValue(def, item) {
    var node = field(def, item);
    var inp = node.querySelector('[name]');
    if (inp && inp.type !== 'checkbox' && item[def[0]] != null) inp.value = item[def[0]];
    return node;
  }

  function openForm(kind, item) {
    var spec = FORMS[kind === 'trip' ? 'trip' : kind];
    item = item || null;
    var data = Object.assign({}, kind === 'trip' ? TRIP : (item || defaults(kind)));
    current = { kind: kind, id: item ? item.id : '' };
    $('dlgTitle').textContent = kind === 'trip' ? spec.title : (item ? 'Edit ' : 'Add ') + spec.title.toLowerCase();
    showErr('');
    var box = clear($('dlgFields'));
    spec.fields().forEach(function (def) {
      if (Array.isArray(def[0])) box.appendChild(el('div', { class: 'row2' }, def.map(function (d) { return fieldWithValue(d, data); })));
      else box.appendChild(fieldWithValue(def, data));
    });
    var foot = clear($('dlgFoot'));
    if (item && kind !== 'trip') {
      var del = el('button', { type: 'button', class: 'btn danger', text: 'Delete' });
      del.addEventListener('click', function () {
        if (!del.classList.contains('armed')) { del.classList.add('armed'); del.textContent = 'Click again to delete'; return; }
        submit('remove');
      });
      foot.appendChild(del);
    }
    foot.appendChild(el('span', { class: 'sp' }));
    foot.appendChild(el('button', { type: 'button', class: 'btn ghost', 'data-close': '1', text: 'Cancel' }));
    foot.appendChild(el('button', { type: 'submit', class: 'btn', value: 'save', text: item || kind === 'trip' ? 'Save' : 'Add' }));
    if (!dlg.open) dlg.showModal();
    var first = box.querySelector('input:not([type=checkbox]),textarea,select');
    if (first) first.focus();
  }
  var lastDay = '';
  function defaults(kind) {
    if (kind === 'plan') return { day: lastDay || TRIP.start || '' };
    if (kind === 'members') return { status: 'going' };
    if (kind === 'gear') return { kind: 'group' };
    if (kind === 'budget') return { per: 'total' };
    return {};
  }
  function showErr(msg) { var e = $('dlgErr'); e.textContent = msg; e.hidden = !msg; }

  async function submit(mode) {
    var kind = current.kind, body;
    if (mode === 'remove') body = { action: 'remove', t: SLUG, coll: kind, id: current.id };
    else {
      var bad = dlgForm.querySelector(':invalid');
      if (bad) { bad.reportValidity(); return; }
      var data = {};
      dlgForm.querySelectorAll('#dlgFields [name]').forEach(function (x) { data[x.name] = x.type === 'checkbox' ? x.checked : x.value; });
      if (kind === 'plan') lastDay = data.day;
      body = kind === 'trip' ? { action: 'update', t: SLUG, fields: data } : { action: 'save', t: SLUG, coll: kind, id: current.id, data: data };
    }
    var btns = dlg.querySelectorAll('.df button');
    btns.forEach(function (b) { b.disabled = true; });
    try {
      apply(await Jom.api(body));
      dlg.close();
      Jom.toast(mode === 'remove' ? 'Deleted.' : 'Saved.');
    } catch (e) {
      showErr(e.message);
    }
    btns.forEach(function (b) { b.disabled = false; });
  }
  dlgForm.addEventListener('submit', function (ev) { ev.preventDefault(); if (current && current.kind !== 'access') submit('save'); });
  dlg.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-close]')) dlg.close();
    else if (ev.target === dlg) dlg.close();       // click on the backdrop
  });

  // ---------- sharing (owner) ----------
  function openAccess() {
    current = { kind: 'access' };
    $('dlgTitle').textContent = 'Sharing';
    showErr('');
    var box = clear($('dlgFields'));
    var vis = { private: 'Private: only you and the people below, after signing in.', unlisted: 'Anyone with the link can view. Not listed on the home page.', public: 'Public: listed on the home page, anyone can view.' };
    box.appendChild(el('p', { style: 'margin:0 0 6px' }, [el('b', { text: 'Visibility: ' }), vis[TRIP.visibility]]));
    box.appendChild(el('p', { class: 'hint', text: 'Change it in “Edit details”. Phone numbers, payments and member notes are only shown to the people below.' }));
    var link = location.origin + location.pathname + '?t=' + SLUG;
    var linkIn = el('input', { type: 'text', readonly: true, value: link, 'aria-label': 'Trip link' });
    box.appendChild(el('div', { class: 'inline-form', style: 'margin-bottom:20px' }, [linkIn, el('button', { type: 'button', class: 'btn ghost', text: 'Copy link', onclick: async function () { Jom.toast(await Jom.copyText(link) ? 'Link copied.' : 'Could not copy.', false); } })]));

    box.appendChild(el('h3', { style: 'margin:0 0 8px', text: 'People' }));
    var tb = el('tbody');
    tb.appendChild(el('tr', null, [el('td', null, [TRIP.owner_name || TRIP.owner, el('span', { class: 'sub', text: '@' + TRIP.owner })]), el('td', { text: 'Owner' }), el('td')]));
    Object.keys(TRIP.access || {}).forEach(function (u) {
      var sel = el('select', { 'aria-label': 'Role for ' + u, style: 'min-height:36px;padding:4px 8px' }, [el('option', { value: 'editor', text: 'Can edit' }), el('option', { value: 'viewer', text: 'Can view' })]);
      sel.value = TRIP.access[u];
      sel.addEventListener('change', function () { setAccess(u, sel.value); });
      tb.appendChild(el('tr', null, [
        el('td', null, [(TRIP.access_names || {})[u] || u, el('span', { class: 'sub', text: '@' + u })]),
        el('td', null, [sel]),
        el('td', { class: 'act' }, [iconBtn('Remove ' + u, '<path d="M18 6 6 18M6 6l12 12"/>', function () { setAccess(u, ''); })])
      ]));
    });
    box.appendChild(el('table', { style: 'margin-bottom:14px' }, [tb]));
    var uIn = el('input', { type: 'text', placeholder: 'username', autocapitalize: 'none', spellcheck: 'false', 'aria-label': 'Username to add' });
    var rIn = el('select', { 'aria-label': 'Role' }, [el('option', { value: 'editor', text: 'Can edit' }), el('option', { value: 'viewer', text: 'Can view' })]);
    box.appendChild(el('div', { class: 'inline-form' }, [uIn, rIn, el('button', { type: 'button', class: 'btn', text: 'Add', onclick: function () { if (uIn.value.trim()) setAccess(uIn.value.trim(), rIn.value); } })]));
    box.appendChild(el('p', { class: 'hint', style: 'margin-top:8px', text: 'They need an account first: send them to the sign-in page to create one, then add their username here.' }));

    // Danger zone
    var conf = el('input', { type: 'text', placeholder: TRIP.title, 'aria-label': 'Type the trip name to delete' });
    var delBtn = el('button', { type: 'button', class: 'btn danger', text: 'Delete trip' });
    delBtn.addEventListener('click', async function () {
      try {
        await Jom.api({ action: 'delete', t: SLUG, confirm: conf.value });
        location.href = './';
      } catch (e) { showErr(e.message); }
    });
    box.appendChild(el('details', { style: 'margin-top:22px;border-top:1px solid var(--line);padding-top:14px' }, [
      el('summary', { style: 'cursor:pointer;color:var(--out);font-weight:700', text: 'Delete this trip' }),
      el('p', { class: 'hint', style: 'margin:10px 0', text: 'This removes the trip for everyone. Type the trip name to confirm.' }),
      el('div', { class: 'inline-form' }, [conf, delBtn])
    ]));
    var foot = clear($('dlgFoot'));
    foot.appendChild(el('span', { class: 'sp' }));
    foot.appendChild(el('button', { type: 'button', class: 'btn', 'data-close': '1', text: 'Done' }));
    if (!dlg.open) dlg.showModal();
  }
  async function setAccess(u, role) {
    try {
      apply(await Jom.api({ action: 'access', t: SLUG, username: u, role: role }));
      openAccess();
      Jom.toast(role ? 'Saved.' : 'Removed.');
    } catch (e) { showErr(e.message); }
  }

  // ---------- buttons ----------
  document.querySelector('main').addEventListener('click', function (ev) {
    var b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.add) openForm(b.dataset.add, null);
    else if (b.dataset.do === 'editTrip') openForm('trip', null);
    else if (b.dataset.do === 'access') openAccess();
    else if (b.dataset.copy) copySection(b);
  });

  // ---------- copy for WhatsApp (*bold*) ----------
  var COPY_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
  var CHECK_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
  document.querySelectorAll('button.copy').forEach(function (b) { b.innerHTML = COPY_ICON; });
  function link() { return location.origin + location.pathname + '?t=' + SLUG; }
  function headLines() {
    var t = TRIP, out = ['*' + t.title + '*'];
    if (t.tagline) out.push(t.tagline);
    if (t.start) out.push('*Date:* ' + dateRange(t.start, t.end));
    if (t.destination) out.push('*Destination:* ' + t.destination);
    if (t.meet) out.push('*Meet:* ' + t.meet);
    if (t.contact) out.push('*Contact:* ' + t.contact);
    return out;
  }
  var COPIERS = {
    overview: function () {
      var out = headLines();
      if (TRIP.summary) out.push('', TRIP.summary);
      var n = noteLines(TRIP.notes);
      if (n.length) { out.push('', '*Notes*'); n.forEach(function (x) { out.push('• ' + x); }); }
      return out;
    },
    plan: function () {
      var out = ['*' + TRIP.title + ' – Tentative*'];
      document.querySelectorAll('#planBody .day').forEach(function (d) {
        out.push('', '*' + d.querySelector('h3').textContent.replace(/^(Day \d+)/, '$1 · ') + '*');
        d.querySelectorAll('tr').forEach(function (tr) {
          var tds = tr.querySelectorAll('td');
          var what = tds[1].firstChild.textContent, sub = Array.from(tds[1].querySelectorAll('.sub')).map(function (s) { return s.textContent; });
          out.push((tds[0].textContent ? tds[0].textContent + ' – ' : '• ') + what + (sub[0] ? ' (' + sub[0] + ')' : ''));
        });
      });
      return out;
    },
    members: function () {
      var g = byStatus('going'), m = byStatus('maybe');
      var out = ['*' + TRIP.title + ' – Members*', '*Going (' + g.length + ')*'];
      g.forEach(function (x, i) { out.push((i + 1) + '. ' + x.name + (x.role ? ' (' + x.role + ')' : '')); });
      if (m.length) { out.push('', '*Maybe (' + m.length + ')*'); m.forEach(function (x, i) { out.push((i + 1) + '. ' + x.name); }); }
      return out;
    },
    gear: function () {
      var g = TRIP.gear.filter(function (x) { return x.kind !== 'personal'; }), p = TRIP.gear.filter(function (x) { return x.kind === 'personal'; });
      var out = ['*' + TRIP.title + ' – What to bring*'];
      if (p.length) { out.push('', '*Everyone brings*'); p.forEach(function (x) { out.push('• ' + x.item + (x.qty ? ' × ' + x.qty : '')); }); }
      if (g.length) { out.push('', '*Shared gear*'); g.forEach(function (x) { out.push('• ' + x.item + (x.qty ? ' × ' + x.qty : '') + ' – ' + (x.who || 'not assigned')); }); }
      return out;
    },
    budget: function () {
      var out = ['*' + TRIP.title + ' – Budget*', ''];
      TRIP.budget.forEach(function (c) { out.push('• ' + c.item + ': ' + money(c.amount) + (c.per === 'person' ? ' per person' : '')); });
      out.push('');
      Array.from(document.querySelectorAll('#budStats .stat')).forEach(function (s) { out.push('*' + s.querySelector('small').textContent + ':* ' + s.querySelector('b').textContent); });
      return out;
    }
  };
  async function copySection(btn) {
    var lines = COPIERS[btn.dataset.copy]().concat(['', link()]);
    var ok = await Jom.copyText(lines.join('\n'));
    btn.innerHTML = ok ? CHECK_ICON : COPY_ICON;
    btn.classList.toggle('ok', ok);
    Jom.toast(ok ? 'Copied. Paste it in WhatsApp.' : 'Could not copy.', !ok);
    setTimeout(function () { btn.innerHTML = COPY_ICON; btn.classList.remove('ok'); }, 2000);
  }

  // ---------- collapse sections + highlight nav ----------
  var CKEY = 'jom-collapsed-' + SLUG, collapsed = {};
  try { (JSON.parse(localStorage.getItem(CKEY)) || []).forEach(function (id) { collapsed[id] = 1; }); } catch (e) {}
  function setCollapsed(sec, hide) {
    sec.classList.toggle('collapsed', hide);
    sec.querySelector('.tog').setAttribute('aria-expanded', String(!hide));
    if (hide) collapsed[sec.id] = 1; else delete collapsed[sec.id];
    try { localStorage.setItem(CKEY, JSON.stringify(Object.keys(collapsed))); } catch (e) {}
  }
  document.querySelectorAll('main section[id]').forEach(function (sec) {
    var h2 = sec.querySelector('.head h2');
    var b = el('button', { type: 'button', class: 'tog', title: 'Show / hide' });
    while (h2.firstChild) b.appendChild(h2.firstChild);
    h2.appendChild(b);
    b.addEventListener('click', function () { setCollapsed(sec, !sec.classList.contains('collapsed')); });
    setCollapsed(sec, !!collapsed[sec.id] && location.hash !== '#' + sec.id);
  });
  var navLinks = Array.from(document.querySelectorAll('.topnav a[href^="#"]'));
  navLinks.forEach(function (a) {
    a.addEventListener('click', function () { var s = document.querySelector(a.getAttribute('href')); if (s && s.classList.contains('collapsed')) setCollapsed(s, false); });
  });
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        navLinks.forEach(function (a) { a.classList.toggle('on', a.getAttribute('href') === '#' + en.target.id); });
      });
    }, { rootMargin: '-60px 0px -65% 0px' });
    navLinks.forEach(function (a) { var s = document.querySelector(a.getAttribute('href')); if (s) io.observe(s); });
  }

  // ---------- start ----------
  render();
  if (/[?&]new=1/.test(location.search)) {
    history.replaceState(null, '', location.pathname + '?t=' + SLUG);
    if (CAN_EDIT) openForm('trip', null);
  }
  // Pick up changes made by others (not while a dialog is open).
  setInterval(async function () {
    if (document.hidden || dlg.open) return;
    try {
      var res = await fetch('data.php?t=' + encodeURIComponent(SLUG), { cache: 'no-store', credentials: 'same-origin' });
      var d = await res.json();
      if (d.ok && d.trip.updated !== TRIP.updated) { ROLE = d.role; apply(d); }
    } catch (e) {}
  }, 30000);
})();
