// Trip page: draws every section from TRIP (sent by trip.php) and edits through data.php.
(function () {
  var el = Jom.el, rich = Jom.rich;
  var CAN_EDIT = ADMIN_MODE;                // ?zabil or ?<trip admin>: edit buttons (saving asks for the key)
  var IS_OWNER = OWNER_MODE;                 // superadmin: delete, settings, private member details, trip admins
  var KNOWN = ROLE === 'owner';              // superadmin key entered: sees phones / payment / age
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
    return d.toLocaleDateString('ms-MY', o);
  }
  function dateRange(a, b) {
    if (!a) return '';
    if (!b || b === a) return parseDay(a).toLocaleDateString('ms-MY', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' });
    // With day names: "Khamis, 7 Jan – Jumaat, 8 Jan 2027".
    var da = parseDay(a), db = parseDay(b);
    var sameY = da.getFullYear() === db.getFullYear();
    return da.toLocaleDateString('ms-MY', sameY ? { weekday: 'long', day: 'numeric', month: 'short' } : { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }) +
      ' – ' + db.toLocaleDateString('ms-MY', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' });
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
  // Age in whole years on the trip's first day (today if the trip has no date).
  function ageOf(m) {
    var b = parseDay(m.dob), r = parseDay(TRIP.start) || new Date();
    if (!b) return null;
    var a = r.getFullYear() - b.getFullYear();
    if (r.getMonth() < b.getMonth() || (r.getMonth() === b.getMonth() && r.getDate() < b.getDate())) a--;
    return a < 0 ? null : a;
  }
  function fmtLong(s) { var d = parseDay(s); return d ? d.toLocaleDateString('ms-MY', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }) : ''; }
  function fmtDate(s) { var d = parseDay(s); return d ? d.toLocaleDateString('ms-MY', { day: 'numeric', month: 'short', year: 'numeric' }) : ''; }
  function showPaid() { return KNOWN && !TRIP.hide_paid; }
  function carOf(m) { return m.car ? (TRIP.cars || []).filter(function (c) { return c.id === m.car; })[0] || null : null; }
  function memberById(id) { return TRIP.members.filter(function (m) { return m.id === id; })[0] || null; }
  var CHILD_UNDER = 12, SENIOR_FROM = 60;
  function byStatus(s) { return TRIP.members.filter(function (m) { return (m.status || 'going') === s; }); }
  function iconBtn(title, path, onclick) {
    var b = el('button', { type: 'button', class: 'ico ed', title: title, 'aria-label': title, onclick: onclick });
    b.innerHTML = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
    return b;
  }
  var PENCIL = '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>';
  function editBtn(coll, item, label) {
    return iconBtn('Sunting ' + label, PENCIL, function () { openForm(coll, item); });
  }
  function clear(node) { while (node.firstChild) node.removeChild(node.firstChild); return node; }
  function $(id) { return document.getElementById(id); }

  // ---------- header ----------
  function renderHero() {
    var t = TRIP, hero = $('hero');
    document.title = t.title + ' · ' + document.title.split(' · ').pop();
    $('tTitle').textContent = t.title;
    clear($('tTagline')).append.apply($('tTagline'), rich(t.tagline));
    $('tTagline').hidden = !t.tagline;
    if (t.cover) {
      hero.classList.add('has-img');
      hero.style.setProperty('--hero-img', 'url(' + JSON.stringify(t.cover) + ')');
    } else {
      hero.classList.remove('has-img');
      hero.style.removeProperty('--hero-img');
    }
    var type = TYPES[t.type] ? t.type : 'camping';
    document.body.className = document.body.className.replace(/\btheme-\w+/, '').trim() + ' theme-' + type;
    var tc = document.querySelector('meta[name=theme-color]');
    if (tc) tc.content = getComputedStyle(document.body).getPropertyValue('--pine').trim();
    var k = clear($('kicker'));
    k.appendChild(el('span', { class: 'pill vis', text: TYPES[type] }));
    if (t.start) {
      var end = t.end || t.start, today = todayStr(), txt;
      if (end < today) txt = 'Selesai';
      else if (t.start <= today) txt = 'Sedang berlangsung';
      else { var n = daysBetween(today, t.start); txt = n === 1 ? 'Esok' : n + ' hari lagi'; }
      k.appendChild(el('span', { class: 'pill vis', text: txt }));
    }
    var meta = clear($('tMeta'));
    [['Tarikh', dateRange(t.start, t.end) + (t.start && t.end && t.end !== t.start ? ' (' + (daysBetween(t.start, t.end) + 1) + ' hari)' : '')],
      ['Destinasi', t.destination], ['Berkumpul', t.meet], ['Hubungi', t.contact]].forEach(function (p) {
      if (p[1]) meta.appendChild(el('span', null, [el('b', { text: p[0] }), el('span', null, rich(p[1]))]));
    });
    meta.hidden = !meta.firstChild;
    var share = ['*' + t.title + '*', dateRange(t.start, t.end), t.destination, location.origin + BASE + SLUG].filter(Boolean).join('\n');
    $('waShare').href = 'https://wa.me/?text=' + encodeURIComponent(share);
  }

  // ---------- overview ----------
  function renderOverview() {
    var b = clear($('ovBody')), t = TRIP;
    var notes = t.hide_notes ? [] : noteLines(t.notes);
    if (t.summary) b.appendChild(el('p', { class: 'prose' }, rich(t.summary)));
    if (notes.length) b.appendChild(el('ul', { class: 'notes' }, notes.map(function (n) { return el('li', null, rich(n)); })));
    if (!t.summary && !notes.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Tambah tarikh, destinasi, tempat berkumpul dan catatan melalui “Sunting maklumat”.' : 'Belum ada maklumat.' }));
    }
  }

  // ---------- documents ----------
  var IMG_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
  var DOC_ACCEPT = '.pdf,.jpg,.jpeg,.png,.webp,.gif,.txt,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx';
  var DOC_MAX = 4 * 1024 * 1024;
  function docUrl(d, download) {
    return BASE + 'data.php?t=' + encodeURIComponent(SLUG) + '&doc=' + encodeURIComponent(d.id) + (download ? '&dl=1' : '');
  }
  function fileSize(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
  function renderDocs() {
    var docs = TRIP.docs || [];
    $('docCount').textContent = docs.length ? '(' + docs.length + ')' : '';
    var b = clear($('docBody'));
    if (!docs.length) {
      b.appendChild(el('p', { class: 'empty', text: 'Belum ada dokumen. Muat naik tentatif PDF, tiket, permit atau peta untuk rujukan semua ahli.' }));
      return;
    }
    b.appendChild(el('ul', { class: 'docs' }, docs.map(function (d) {
      var isImg = IMG_EXT.indexOf(d.ext) >= 0;
      var thumb = isImg ? el('img', { src: docUrl(d), alt: '', loading: 'lazy' }) : el('span', { text: (d.ext || '?').toUpperCase() });
      var sub = [d.name, d.size ? fileSize(d.size) : ''].filter(Boolean).join(' · ');
      var dl = el('a', { class: 'ico', href: docUrl(d, true), title: 'Muat turun ' + d.title, 'aria-label': 'Muat turun ' + d.title });
      dl.innerHTML = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>';
      return el('li', null, [
        el('a', { class: 'thumb' + (isImg ? ' img' : ''), href: docUrl(d), target: '_blank', rel: 'noopener', tabindex: '-1', 'aria-hidden': 'true' }, [thumb]),
        el('div', { class: 'txt' }, [
          el('a', { class: 'item', href: docUrl(d), target: '_blank', rel: 'noopener', text: d.title }),
          d.private ? el('span', { class: 'tag', text: 'Admin sahaja' }) : null,
          el('span', { class: 'sub', text: sub }),
          d.note ? el('span', { class: 'sub' }, rich(d.note)) : null
        ]),
        el('span', { class: 'act' }, [dl, editBtn('docs', d, d.title)])
      ]);
    })));
  }

  function openUpload() {
    current = { kind: 'upload', id: '' };
    $('dlgTitle').textContent = 'Muat naik dokumen';
    showErr('');
    var box = clear($('dlgFields'));
    var file = el('input', { type: 'file', name: 'file', accept: DOC_ACCEPT, required: true });
    var title = el('input', { type: 'text', name: 'title', maxlength: 120, placeholder: 'cth. Tiket feri, Permit masuk hutan' });
    file.addEventListener('change', function () {
      var f = file.files[0];
      if (f && !title.value) title.value = f.name.replace(/\.[^.]+$/, '');
    });
    box.appendChild(el('label', { class: 'f' }, [el('span', { text: 'Fail' }), file, el('small', { text: 'PDF, gambar, Word, Excel, PowerPoint atau teks. Had 4 MB.' })]));
    box.appendChild(el('label', { class: 'f' }, [el('span', { text: 'Tajuk' }), title]));
    box.appendChild(fieldWithValue(['note', 'Catatan', 'text', { max: 300 }], {}));
    if (IS_OWNER) box.appendChild(fieldWithValue(['private', 'Admin sahaja', 'check', { help: 'Hanya superadmin nampak dokumen ini (cth. salinan IC, resit bayaran).' }], {}));
    var foot = clear($('dlgFoot'));
    foot.appendChild(el('span', { class: 'sp' }));
    foot.appendChild(el('button', { type: 'button', class: 'btn ghost', 'data-close': '1', text: 'Batal' }));
    foot.appendChild(el('button', { type: 'submit', class: 'btn', value: 'save', text: 'Muat naik' }));
    if (!dlg.open) dlg.showModal();
    file.focus();
  }

  async function uploadDoc() {
    var get = function (n) { return dlgForm.querySelector('#dlgFields [name=' + n + ']'); };
    var f = get('file').files[0];
    if (!f) { get('file').reportValidity(); return; }
    if (f.size > DOC_MAX) { showErr('Fail terlalu besar (had 4 MB).'); return; }
    var btns = dlg.querySelectorAll('.df button');
    btns.forEach(function (b) { b.disabled = true; });
    var submitBtn = dlg.querySelector('.df button[type=submit]');
    submitBtn.textContent = 'Memuat naik…';
    try {
      var unlocked = (await Jom.api({ action: 'unlock', t: SLUG })).unlocked;   // asks for the key if this browser has none
      var res = await fetch(BASE + 'data.php?upload=1&t=' + encodeURIComponent(SLUG), {
        method: 'POST', body: f, credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/octet-stream',
          'X-File-Name': encodeURIComponent(f.name),
          'X-Doc-Title': encodeURIComponent(get('title').value.trim()),
          'X-Doc-Note': encodeURIComponent(get('note').value.trim()),
          'X-Doc-Private': get('private') && get('private').checked ? '1' : '0'
        }
      });
      var d;
      try { d = await res.json(); } catch (e) { throw new Error(res.status === 413 ? 'Fail terlalu besar (had 4 MB).' : 'Respons pelayan tidak dijangka (HTTP ' + res.status + ').'); }
      if (!d.ok) throw new Error(d.error || 'Gagal memuat naik.');
      if (unlocked) { location.reload(); return; }
      apply(d);
      dlg.close();
      Jom.toast('Dimuat naik.');
    } catch (e) {
      if (!e.cancelled) showErr(e.message);
    }
    submitBtn.textContent = 'Muat naik';
    btns.forEach(function (b) { b.disabled = false; });
  }

  // ---------- tentative ----------
  function renderPlan() {
    var b = clear($('planBody'));
    var items = TRIP.plan.map(function (p, i) { return [p, i]; });
    $('planCount').textContent = items.length ? '(' + items.length + ')' : '';
    if (!items.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Belum ada aktiviti. Tambah yang pertama melalui “+ Aktiviti”.' : 'Tentatif belum ditetapkan.' }));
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
      if (!g.day) head = el('h3', null, ['Belum dijadualkan']);
      else {
        var n = TRIP.start ? daysBetween(TRIP.start, g.day) + 1 : 0;
        head = n >= 1 ? el('h3', null, ['Hari ' + n, el('small', { text: fmtDay(g.day, true) })]) : el('h3', null, [fmtDay(g.day, true)]);
      }
      var tb = el('tbody');
      g.rows.forEach(function (p) {
        var sub = [p.where, p.note].filter(Boolean);
        tb.appendChild(el('tr', null, [
          el('td', { class: 't', text: p.time || '' }),
          el('td', null, [el('span', null, rich(p.what))].concat(sub.map(function (s) { return el('span', { class: 'sub' }, rich(s)); }))),
          el('td', { class: 'act' }, [editBtn('plan', p, p.what)])
        ]));
      });
      b.appendChild(el('div', { class: 'day' }, [head, el('table', null, [tb])]));
    });
  }

  // ---------- members ----------
  var STATUS = { going: 'Sah ikut', maybe: 'Belum pasti', out: 'Tidak ikut' };
  function renderMembers() {
    var going = byStatus('going'), maybe = byStatus('maybe'), out = byStatus('out');
    $('memCount').textContent = TRIP.members.length ? '(' + going.length + ' ikut)' : '';
    var st = clear($('memStats'));
    if (TRIP.members.length) {
      // "Belum pasti" and "Tidak ikut" only show when someone is in them.
      [['going', STATUS.going, going.length], ['maybe', STATUS.maybe, maybe.length], ['out', STATUS.out, out.length]].filter(function (s) { return s[0] === 'going' || s[2] > 0; }).forEach(function (s) {
        st.appendChild(el('div', { class: 'stat ' + s[0] }, [el('small', { text: s[1] }), el('b', { text: String(s[2]) })]));
      });
      if (KNOWN) {
        var paid = going.filter(function (m) { return m.paid; }).length;
        if (showPaid()) st.appendChild(el('div', { class: 'stat money' }, [el('small', { text: 'Sudah bayar' }), el('b', { text: paid + ' / ' + going.length })]));
        var ages = going.map(ageOf), known = ages.filter(function (a) { return a !== null; });
        var oku = going.filter(function (m) { return m.oku; }).length;
        if (known.length || oku) {
          var kids = known.filter(function (a) { return a < CHILD_UNDER; }).length, old = known.filter(function (a) { return a >= SENIOR_FROM; }).length;
          var parts = [kids + ' kanak-kanak', (known.length - kids - old) + ' dewasa', old + ' warga emas'];
          if (known.length < going.length) parts.push((going.length - known.length) + ' tiada tarikh lahir');
          st.appendChild(el('div', { class: 'stat age' }, [el('small', { text: 'Umur (yang ikut)' }), el('b', { text: known.length ? Math.min.apply(null, known) + '–' + Math.max.apply(null, known) + ' tahun' : '—' }),
            el('span', { class: 'sub', text: parts.join(' · ') })]));
          st.appendChild(el('div', { class: 'stat oku' }, [el('small', { text: 'OKU' }), el('b', { text: String(oku) })]));
        }
      }
    }
    st.hidden = !TRIP.members.length;
    renderJoin();
    $('copyFullBtn').hidden = !KNOWN || !TRIP.members.length;

    var b = clear($('memBody'));
    if (!TRIP.members.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Belum ada ahli. Tambah orang melalui “+ Ahli”.' : 'Belum ada sesiapa ditambah.' }));
      return;
    }
    var head = [el('th', { class: 'n', text: '#' }), el('th', { text: 'Nama' })];
    // Age column only when someone has a date of birth.
    var showAge = KNOWN && TRIP.members.some(function (m) { return m.dob; });
    if (showAge) head.push(el('th', { class: 'num', text: 'Umur' }));
    head.push(el('th', { class: 'hide-sm', text: 'Kenderaan / tempat duduk' }), el('th', { text: 'Status' }));
    if (showPaid()) head.push(el('th', { text: 'Bayar' }));
    head.push(el('th', { class: 'act' }));
    var tb = el('tbody');
    var n = 0;
    going.concat(maybe, out).forEach(function (m) {
      var nameCell = [el('span', { class: 'nm', text: m.name })];
      if (m.role) nameCell.push(el('span', { class: 'tag', text: m.role }));
      if (KNOWN && m.oku) nameCell.push(el('span', { class: 'tag oku', title: m.oku_note || 'Orang kurang upaya', text: 'OKU' }));
      if (KNOWN && m.oku && m.oku_note) nameCell.push(el('span', { class: 'sub', text: 'OKU: ' + m.oku_note }));
      if (m.self && CAN_EDIT) nameCell.push(el('span', { class: 'tag new', title: 'Mendaftar sendiri melalui borang', text: 'daftar sendiri' }));
      var rideTxt = [carOf(m) ? carOf(m).name : '', m.ride].filter(Boolean).join(' · ');
      if (rideTxt) nameCell.push(el('span', { class: 'sub show-sm', text: rideTxt }));
      if (KNOWN && m.phone) nameCell.push(el('span', { class: 'sub' }, [el('a', { href: 'tel:' + m.phone.replace(/[^+0-9]/g, ''), text: m.phone })]));
      if (KNOWN && m.note) nameCell.push(el('span', { class: 'sub' }, rich(m.note)));
      var row = [
        el('td', { class: 'n', text: m.status === 'out' ? '' : String(++n) }),
        el('td', null, nameCell)
      ];
      if (showAge) {
        var age = ageOf(m);
        row.push(el('td', { class: 'num', title: m.dob ? 'Lahir ' + fmtDate(m.dob) : 'Tiada tarikh lahir', text: age === null ? '—' : String(age) }));
      }
      row.push(
        el('td', { class: 'hide-sm', text: rideTxt }),
        el('td', null, [el('span', { class: 'pill ' + (m.status || 'going'), text: STATUS[m.status || 'going'] })])
      );
      if (showPaid()) {
        var cb = el('input', { type: 'checkbox', 'aria-label': m.name + ' sudah bayar', checked: !!m.paid, disabled: !CAN_EDIT, style: 'width:19px;height:19px;accent-color:var(--ok)' });
        cb.checked = !!m.paid;
        cb.addEventListener('change', function () { quickSave('members', m, { paid: cb.checked }, cb); });
        row.push(el('td', null, [cb]));
      }
      row.push(el('td', { class: 'act' }, [editBtn('members', m, m.name)]));
      tb.appendChild(el('tr', { class: m.status === 'out' ? 'is-out' : null }, row));
    });
    b.appendChild(el('table', null, [el('thead', null, [el('tr', null, head)]), tb]));
  }

  // ---------- carpool ----------
  function renderCars() {
    var cars = TRIP.cars || [];
    var riders = TRIP.members.filter(function (m) { return m.status !== 'out'; });
    var none = riders.filter(function (m) { return !carOf(m); });
    $('carCount').textContent = cars.length ? '(' + cars.length + ')' : '';
    var st = clear($('carStats'));
    var seats = cars.reduce(function (n, c) { return n + (+c.seats || 0); }, 0);
    st.hidden = !cars.length;
    if (cars.length) {
      st.appendChild(el('div', { class: 'stat going' }, [el('small', { text: 'Tempat duduk diisi' }), el('b', { text: (riders.length - none.length) + ' / ' + seats })]));
      st.appendChild(el('div', { class: 'stat ' + (none.length ? 'maybe' : 'going') }, [el('small', { text: 'Belum ada kenderaan' }), el('b', { text: String(none.length) })]));
    }
    var b = clear($('carBody'));
    if (!cars.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Belum ada kenderaan. Tambah kereta atau van melalui “+ Kenderaan”, kemudian masukkan penumpang.' : 'Kenderaan belum ditetapkan.' }));
      return;
    }
    b.appendChild(el('div', { class: 'cars' }, cars.map(function (c) {
      var inCar = riders.filter(function (m) { return m.car === c.id; });
      var driver = memberById(c.driver);
      inCar.sort(function (x, y) { return (x.id === c.driver ? -1 : 0) - (y.id === c.driver ? -1 : 0); });
      var full = c.seats && inCar.length >= c.seats;
      var when = [c.from, c.time].filter(Boolean).join(', ');
      var list = el('ol', { class: 'riders' }, inCar.map(function (m, i) {
        var out = iconBtn('Keluarkan ' + m.name + ' dari ' + c.name, '<path d="M18 6 6 18M6 6l12 12"/>', function () { quickSave('members', m, { car: '' }, this); });
        return el('li', null, [el('span', { class: 'rn', text: (i + 1) + '.' }), el('span', { text: m.name }), m.id === c.driver ? el('span', { class: 'tag', text: 'pemandu' }) : null, m.status === 'maybe' ? el('span', { class: 'tag', text: 'belum pasti' }) : null, out]);
      }));
      var add = null;
      if (CAN_EDIT && none.length) {
        add = el('select', { class: 'ed add-rider', 'aria-label': 'Tambah penumpang ke ' + c.name }, [el('option', { value: '', text: full ? '+ Penumpang (sudah penuh)' : '+ Penumpang' })].concat(none.map(function (m) { return el('option', { value: m.id, text: m.name }); })));
        add.addEventListener('change', function () { var m = memberById(add.value); if (m) quickSave('members', m, { car: c.id }, add); });
      }
      return el('div', { class: 'car' + (full ? ' full' : '') }, [
        el('div', { class: 'car-h' }, [el('h3', { text: c.name }), el('span', { class: 'seat', text: inCar.length + ' / ' + (c.seats || '?') }), editBtn('cars', c, c.name)]),
        driver ? el('span', { class: 'sub', text: 'Pemandu: ' + driver.name }) : null,
        when ? el('span', { class: 'sub' }, rich('Bertolak: ' + when)) : null,
        c.note ? el('span', { class: 'sub' }, rich(c.note)) : null,
        inCar.length ? list : el('p', { class: 'sub', text: 'Belum ada penumpang.' }),
        add
      ]);
    })));
    if (none.length) {
      b.appendChild(el('p', { class: 'hint', style: 'margin:14px 0 0' }, [el('b', { text: 'Belum ada kenderaan: ' }), none.map(function (m) { return m.name; }).join(', ')]));
    }
  }

  // Sign-up form for visitors (when the owner turned it on).
  function renderJoin() {
    var box = clear($('joinBox'));
    if (!TRIP.joinable || CAN_EDIT) return;
    var mine = localStorage.getItem('jom-joined-' + SLUG);
    if (mine) {
      box.appendChild(el('p', { class: 'hint', text: 'Anda telah mendaftar sebagai ' + mine + '. Untuk mengubahnya, hubungi penganjur.' }));
      return;
    }
    var f = el('form', { class: 'inline-form', style: 'margin:0 0 20px;padding:16px;background:var(--soft);border:1px solid var(--line);border-radius:8px' }, [
      el('label', { class: 'f', style: 'margin:0' }, [el('span', { text: 'Nama anda' }), el('input', { type: 'text', name: 'name', maxlength: '80', required: true, value: '' })]),
      el('label', { class: 'f', style: 'margin:0' }, [el('span', { text: 'Telefon (pilihan)' }), el('input', { type: 'tel', name: 'phone', maxlength: '30', autocomplete: 'tel' })]),
      el('label', { class: 'f', style: 'margin:0;flex-basis:120px' }, [el('span', { text: 'Ikut serta?' }), el('select', { name: 'status' }, [el('option', { value: 'going', text: 'Sah ikut' }), el('option', { value: 'maybe', text: 'Belum pasti' })])]),
      el('button', { class: 'btn', type: 'submit', text: 'Sertai trip' })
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
        Jom.toast('Nama anda telah disenaraikan.');
      } catch (e) { Jom.toast(e.message, true); btn.disabled = false; }
    });
    box.appendChild(el('p', { class: 'hint', text: 'Mahu sertai trip ini? Tambah nama anda. Hanya penganjur dapat melihat nombor telefon anda.' }));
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
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Belum ada senarai. Tambah peralatan bersama (khemah, dapur, peti pertolongan cemas) atau barang peribadi yang setiap orang perlu bawa.' : 'Senarai barang masih kosong.' }));
      return;
    }
    function list(items, isGroup) {
      var my = ticks();
      if (!items.length) return el('ul', { class: 'checks' }, [el('li', null, [el('p', { class: 'empty', text: 'Belum ada apa-apa.' })])]);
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
        var txt = [el('span', { class: 'item' }, rich(g.item)), g.qty ? el('span', { class: 'q', text: ' × ' + g.qty }) : null];
        if (isGroup) txt.push(el('span', { class: 'sub', text: g.who ? 'Dibawa oleh ' + g.who : 'Belum ditetapkan' }));
        if (g.note) txt.push(el('span', { class: 'sub' }, rich(g.note)));
        return el('li', { class: on ? 'done' : null }, [el('label', null, [cb, el('span', { class: 'txt' }, txt)]), editBtn('gear', g, g.item)]);
      }));
    }
    var myN = personal.filter(function (g) { return ticks()[g.id]; }).length;
    if (group.length) {
      b.appendChild(el('div', { class: 'bar', title: packed + ' daripada ' + group.length + ' peralatan bersama sudah siap' }, [el('i', { style: 'width:' + Math.round(packed / group.length * 100) + '%' })]));
    }
    b.appendChild(el('div', { class: 'cols' }, [
      el('div', { class: 'box' }, [el('h3', null, ['Peralatan bersama', el('span', { class: 'count', text: packed + ' / ' + group.length + ' siap' })]), list(group, true)]),
      el('div', { class: 'box' }, [el('h3', null, ['Bawa sendiri', el('span', { class: 'count', text: personal.length ? myN + ' / ' + personal.length + ' ditanda' : '' })]), list(personal, false),
        personal.length ? el('p', { class: 'hint', style: 'margin:0;padding:0 16px 12px', text: 'Tanda anda disimpan pada peranti ini sahaja.' }) : null])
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
      st.appendChild(el('div', { class: 'stat money' }, [el('small', { text: 'Jumlah' }), el('b', { text: money(total) })]));
      if (!TRIP.no_split) st.appendChild(el('div', { class: 'stat going' }, [el('small', { text: 'Seorang' }), el('b', { text: perHead === null ? '—' : money(perHead) }),
        el('span', { class: 'sub', style: 'display:block;color:var(--muted);font-size:.88rem', text: going ? 'dibahagi antara ' + going + ' orang yang sah ikut' : 'belum ada yang sah ikut' })]));
    }
    var b = clear($('budBody'));
    if (!TRIP.budget.length) {
      b.appendChild(el('p', { class: 'empty', text: CAN_EDIT ? 'Belum ada kos. Tambah pengangkutan, makanan, yuran masuk… Kos boleh untuk seluruh kumpulan atau seorang.' : 'Belum ada bajet.' }));
      return;
    }
    var tb = el('tbody');
    TRIP.budget.forEach(function (c) {
      var sub = [c.day ? fmtLong(c.day) : '', c.paid_by ? 'Dibayar oleh ' + c.paid_by : '', c.note].filter(Boolean);
      tb.appendChild(el('tr', null, [
        el('td', null, rich(c.item).concat(sub.map(function (s) { return el('span', { class: 'sub' }, rich(s)); }))),
        el('td', { class: 'hide-sm', text: c.per === 'person' ? 'Seorang' : 'Seluruh kumpulan' }),
        el('td', { class: 'num', text: money(c.amount) + (c.per === 'person' ? ' seorang' : '') }),
        el('td', { class: 'act' }, [editBtn('budget', c, c.item)])
      ]));
    });
    b.appendChild(el('table', null, [el('thead', null, [el('tr', null, [el('th', { text: 'Perkara' }), el('th', { class: 'hide-sm', text: 'Pembahagian' }), el('th', { class: 'num', text: 'Jumlah' }), el('th', { class: 'act' })])]), tb]));
  }

  // Sections a trip can hide (hide_<id>), in page order.
  var SECTIONS = [['docs', 'Dokumen'], ['plan', 'Tentatif'], ['members', 'Ahli'], ['cars', 'Kenderaan'], ['gear', 'Barang'], ['budget', 'Bajet']];
  function applyHidden() {
    SECTIONS.forEach(function (s) {
      var off = !!TRIP['hide_' + s[0]];
      if (s[0] === 'docs') off = off || (!(TRIP.docs || []).length && !CAN_EDIT);   // no documents: visitors see nothing
      $(s[0]).hidden = off;
      var a = document.querySelector('.topnav a[href="#' + s[0] + '"]');
      if (a) a.hidden = off;
    });
  }
  function render() {
    renderHero(); renderOverview(); renderDocs(); renderPlan(); renderMembers(); renderCars(); renderGear(); renderBudget(); applyHidden();
    document.querySelectorAll('.owner-only').forEach(function (x) { x.hidden = !IS_OWNER; });
  }
  function apply(r) {
    // First correct key: reload so the page shows what only the admin sees (phones, payments).
    if (r.unlocked && ROLE === null) { location.reload(); return; }
    // The link moved (e.g. the start date is now in another year): go to the new address.
    if (r.trip && r.trip.slug !== SLUG) { location.href = BASE + r.trip.slug + location.search.replace(/[?&]new=1/, '').replace(/^&/, '?'); return; }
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
    trip: { title: 'Maklumat trip', fields: function () {
      var f = [
        ['title', 'Nama trip', 'text', { req: true, max: 100 }],
        ['type', 'Jenis trip', 'select', { opts: Object.keys(TYPES).map(function (k) { return [k, TYPES[k]]; }), help: 'Menentukan warna tema halaman trip.' }],
        ['tagline', 'Penerangan ringkas', 'text', { max: 160, ph: 'cth. Berkhemah 3H2M di tepi air terjun' }],
        ['destination', 'Destinasi', 'text', { max: 120 }],
        [['start', 'Tarikh mula', 'date'], ['end', 'Tarikh tamat', 'date', { help: 'Biarkan kosong untuk trip sehari.' }]],
        ['meet', 'Tempat dan masa berkumpul', 'text', { max: 160, ph: 'cth. Pintu utama, 6:30 pagi' }],
        ['contact', 'Hubungi penganjur', 'text', { max: 160, ph: 'cth. Ali 012-345 6789' }],
        ['summary', 'Tentang trip ini', 'textarea', { max: 1500 }],
        ['notes', 'Catatan penting', 'textarea', { max: 3000, help: 'Satu catatan setiap baris. Dipaparkan sebagai senarai.' }],
        [['cover', 'Pautan gambar muka depan', 'url', { help: 'Pilihan. Pautan ke gambar (https://…).' }], ['currency', 'Mata wang', 'text', { max: 6 }]]
      ];
      if (IS_OWNER) {
        f.push(['visibility', 'Siapa boleh melihat trip ini', 'select', { opts: [['private', 'Peribadi: perlu kunci untuk melihat'], ['unlisted', 'Sesiapa dengan pautan (tidak disenaraikan)'], ['public', 'Awam: disenaraikan di halaman utama']] }]);
        f.push(['joinable', 'Benarkan pelawat menambah diri ke senarai ahli', 'check', { help: 'Memaparkan borang “Sertai trip” kepada sesiapa yang boleh melihat trip ini.' }]);
        f.push(['hide_paid', 'Tiada kutipan bayaran daripada ahli', 'check', { help: 'Cth. trip keluarga. Menyembunyikan lajur “Bayar” dan kiraan “Sudah bayar”.' }]);
        f.push(['no_split', 'Tidak perlu bahagi bajet seorang', 'check', { help: 'Cth. trip keluarga, semua naik satu kereta. Bajet memaparkan jumlah sahaja.' }]);
        f.push(['hide_notes', 'Maklumat: tunjuk ringkasan sahaja', 'check', { help: 'Menyembunyikan “Catatan penting”. Catatan tidak dipadam.' }]);
        f.push(['', 'Sembunyikan bahagian yang tidak berkaitan', 'group', { items: SECTIONS.map(function (s) { return ['hide_' + s[0], s[1], 'check']; }) }]);
      }
      return f;
    } },
    plan: { title: 'Aktiviti', fields: function () { return [
      [['day', 'Hari', 'date', { help: dayHelp() }], ['time', 'Masa', 'text', { max: 30, ph: 'cth. 7:30 pagi' }]],
      ['what', 'Aktiviti', 'text', { req: true, max: 200 }],
      ['where', 'Tempat', 'text', { max: 120 }],
      ['note', 'Catatan', 'textarea', { max: 500 }]
    ]; } },
    members: { title: 'Ahli', fields: function () { return [
      ['name', 'Nama', 'text', { req: true, max: 80 }],
      [IS_OWNER ? ['phone', 'Telefon', 'tel', { max: 30, help: 'Hanya superadmin nampak.' }] : null, ['role', 'Peranan', 'text', { max: 40, ph: 'cth. Ketua, Pemandu, Paramedik', list: ['Ketua', 'Penolong ketua', 'Pemandu', 'Paramedik', 'Bendahari', 'Tukang masak', 'Jurugambar', 'Penyapu (sweeper)'] }]],
      [['status', 'Ikut trip?', 'select', { opts: [['going', 'Sah ikut'], ['maybe', 'Belum pasti'], ['out', 'Tidak ikut']] }], ['car', 'Kenderaan', 'select', { opts: [['', 'Belum ditetapkan']].concat((TRIP.cars || []).map(function (c) { return [c.id, c.name]; })) }]],
      ['ride', 'Catatan tempat duduk', 'text', { max: 60, ph: 'cth. Depan, Kerusi bayi' }],
      IS_OWNER ? [['dob', 'Tarikh lahir', 'date', { maxToday: true, help: 'Untuk menyemak umur. Hanya superadmin nampak.' }], ['oku_note', 'Keperluan OKU', 'text', { max: 80, ph: 'cth. Kerusi roda, Penglihatan' }]] : null,
      IS_OWNER ? ['oku', 'OKU (orang kurang upaya)', 'check', { help: 'Hanya superadmin nampak.' }] : null,
      IS_OWNER && !TRIP.hide_paid ? ['paid', 'Sudah bayar', 'check'] : null,
      IS_OWNER ? ['note', 'Catatan', 'textarea', { max: 300, help: 'cth. alahan, tiba lewat. Hanya superadmin nampak.' }] : null
    ]; } },
    cars: { title: 'Kenderaan', fields: function () { return [
      ['name', 'Nama kenderaan', 'text', { req: true, max: 60, ph: 'cth. Kereta 1 (Myvi putih), Van sewa' }],
      [['driver', 'Pemandu', 'select', { opts: [['', 'Belum ditetapkan']].concat(TRIP.members.filter(function (m) { return m.status !== 'out'; }).map(function (m) { return [m.id, m.name]; })) }],
        ['seats', 'Tempat duduk (termasuk pemandu)', 'number', {}]],
      [['from', 'Tempat bertolak', 'text', { max: 120, ph: 'cth. Rumah Ali, Seksyen 7' }], ['time', 'Masa bertolak', 'text', { max: 30, ph: 'cth. 7:00 pagi' }]],
      ['note', 'Catatan', 'text', { max: 200 }]
    ]; } },
    gear: { title: 'Barang', fields: function () { return [
      [['item', 'Barang', 'text', { req: true, max: 80 }], ['qty', 'Kuantiti', 'text', { max: 20, ph: 'cth. 2, 5 L' }]],
      ['kind', 'Jenis', 'select', { opts: [['group', 'Peralatan bersama: seorang bawa untuk kumpulan'], ['personal', 'Setiap orang bawa sendiri']] }],
      ['who', 'Dibawa oleh', 'text', { max: 80, list: memberNames(), help: 'Untuk peralatan bersama.' }],
      ['packed', 'Sudah siap / dikemas', 'check'],
      ['note', 'Catatan', 'text', { max: 200 }]
    ]; } },
    docs: { title: 'Dokumen', fields: function () { return [
      ['title', 'Tajuk', 'text', { req: true, max: 120 }],
      ['note', 'Catatan', 'text', { max: 300 }],
      IS_OWNER ? ['private', 'Admin sahaja', 'check', { help: 'Hanya superadmin nampak dokumen ini.' }] : null
    ]; } },
    budget: { title: 'Kos', fields: function () { return [
      ['item', 'Perkara', 'text', { req: true, max: 80, ph: 'cth. Sewa van, Yuran masuk taman' }],
      ['day', 'Tarikh', 'date', { help: 'Pilihan. Harga mungkin berbeza pada hujung minggu atau musim puncak.' }],
      [['amount', 'Jumlah (' + (TRIP.currency || '') + ')', 'number', {}], ['per', 'Pembahagian', 'select', { opts: [['total', 'Untuk seluruh kumpulan'], ['person', 'Seorang']] }]],
      ['paid_by', 'Dibayar oleh', 'text', { max: 80, list: memberNames() }],
      ['note', 'Catatan', 'text', { max: 200 }]
    ]; } }
  };
  function dayHelp() { return TRIP.start ? 'Trip bermula ' + fmtDay(TRIP.start, true) + '.' : ''; }

  var dlg = $('dlg'), dlgForm = dlg.querySelector('form'), current = null;
  function field(def, item) {
    var k = def[0], label = def[1], type = def[2], o = def[3] || {}, v = item[k];
    if (type === 'group') {
      return el('div', { class: 'f' }, [el('span', { text: label }), el('div', { class: 'chkrow' }, o.items.map(function (d) { return field(d, item); }))]);
    }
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
    if (o.maxToday) input.max = todayStr();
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
    $('dlgTitle').textContent = kind === 'trip' ? spec.title : (item ? 'Sunting ' : 'Tambah ') + spec.title.toLowerCase();
    showErr('');
    var box = clear($('dlgFields'));
    spec.fields().filter(Boolean).forEach(function (def) {
      if (Array.isArray(def[0]) || def[0] === null) {
        // A row of two fields; one may be left out (null) for trip admins.
        var parts = def.filter(Boolean);
        if (parts.length === 1) box.appendChild(fieldWithValue(parts[0], data));
        else box.appendChild(el('div', { class: 'row2' }, parts.map(function (d) { return fieldWithValue(d, data); })));
      }
      else box.appendChild(fieldWithValue(def, data));
    });
    var foot = clear($('dlgFoot'));
    if (item && kind !== 'trip' && IS_OWNER) {
      var del = el('button', { type: 'button', class: 'btn danger', text: 'Padam' });
      del.addEventListener('click', function () {
        if (!del.classList.contains('armed')) { del.classList.add('armed'); del.textContent = 'Klik sekali lagi untuk padam'; return; }
        submit('remove');
      });
      foot.appendChild(del);
    }
    foot.appendChild(el('span', { class: 'sp' }));
    foot.appendChild(el('button', { type: 'button', class: 'btn ghost', 'data-close': '1', text: 'Batal' }));
    foot.appendChild(el('button', { type: 'submit', class: 'btn', value: 'save', text: item || kind === 'trip' ? 'Simpan' : 'Tambah' }));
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
    if (kind === 'cars') return { seats: 4 };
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
      Jom.toast(mode === 'remove' ? 'Dipadam.' : 'Disimpan.');
    } catch (e) {
      if (!e.cancelled) showErr(e.message);
    }
    btns.forEach(function (b) { b.disabled = false; });
  }
  dlgForm.addEventListener('submit', function (ev) { ev.preventDefault(); if (!current || current.kind === 'access') return; if (current.kind === 'upload') uploadDoc(); else submit('save'); });
  dlg.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-close]')) dlg.close();
    else if (ev.target === dlg) dlg.close();       // click on the backdrop
  });

  // ---------- sharing (owner) ----------
  function openAccess() {
    current = { kind: 'access' };
    $('dlgTitle').textContent = 'Pautan';
    showErr('');
    var box = clear($('dlgFields'));
    var vis = { private: 'Peribadi: perlu kunci untuk melihat.', unlisted: 'Sesiapa dengan pautan boleh melihat. Tidak disenaraikan di halaman utama.', public: 'Awam: disenaraikan di halaman utama, sesiapa boleh melihat.' };
    box.appendChild(el('p', { style: 'margin:0 0 6px' }, [el('b', { text: 'Keterlihatan: ' }), vis[TRIP.visibility]]));
    box.appendChild(el('p', { class: 'hint', text: 'Ubah melalui “Sunting maklumat”. Nombor telefon, umur, OKU, status bayaran dan catatan ahli hanya dipaparkan kepada superadmin.' }));
    var link = location.origin + BASE + SLUG;
    var linkIn = el('input', { type: 'text', readonly: true, value: link, 'aria-label': 'Pautan trip' });
    box.appendChild(el('div', { class: 'inline-form', style: 'margin-bottom:12px' }, [linkIn, el('button', { type: 'button', class: 'btn ghost', text: 'Salin pautan', onclick: async function () { Jom.toast(await Jom.copyText(link) ? 'Pautan disalin.' : 'Gagal menyalin.', false); } })]));

    // Change the link name (the year stays). The old link keeps working.
    if (KNOWN) {
      var year = SLUG.split('/')[0], rn = el('input', { type: 'text', maxlength: 60, value: SLUG.split('/').slice(1).join('/'), autocapitalize: 'none', spellcheck: 'false', 'aria-label': 'Nama pautan baharu' });
      box.appendChild(el('label', { class: 'f', style: 'margin:0' }, [el('span', { text: 'Tukar nama pautan' })]));
      box.appendChild(el('div', { class: 'inline-form', style: 'margin-bottom:4px' }, [
        el('span', { class: 'hint', style: 'margin:0', text: '…/' + year + '/' }), rn,
        el('button', { type: 'button', class: 'btn ghost', text: 'Tukar', onclick: async function () {
          try {
            var r = await Jom.api({ action: 'rename', t: SLUG, name: rn.value });
            if (r.slug === SLUG) { showErr(''); return; }
            location.href = BASE + r.slug + location.search;
          } catch (e) { showErr(e.message); }
        } })
      ]));
      box.appendChild(el('p', { class: 'hint', style: 'margin:0 0 20px', text: 'Huruf kecil, nombor dan sengkang. Pautan lama masih berfungsi dan dibawa ke pautan baharu. Admin trip perlu memasukkan kunci semula.' }));
    }

    // Trip admins: add and change on this trip only (no deleting, settings or private member details).
    box.appendChild(el('h3', { style: 'margin:6px 0 4px', text: 'Admin trip' }));
    box.appendChild(el('p', { class: 'hint', style: 'margin:0 0 10px', text: 'Boleh menambah dan mengemas kini trip ini sahaja. Tidak boleh memadam, mengubah tetapan, atau melihat telefon, umur dan OKU ahli.' }));
    var admins = TRIP.admins || [];
    if (!KNOWN) box.appendChild(el('div', { class: 'inline-form' }, [
      el('span', { class: 'hint', style: 'flex:1;margin:0', text: 'Masukkan kunci superadmin untuk menambah atau membuang admin trip.' }),
      el('button', { type: 'button', class: 'btn', text: 'Masukkan kunci superadmin', onclick: async function () {
        try { await Jom.api({ action: 'unlock' }); location.reload(); }
        catch (e) { if (!e.cancelled) showErr(e.message); }
      } })
    ]));
    else if (admins.length) box.appendChild(el('ul', { class: 'admins' }, admins.map(function (a) {
      var url = location.origin + BASE + SLUG + '?' + a.name;
      return el('li', null, [
        el('b', { text: a.name }),
        el('code', { text: SLUG + '?' + a.name }),
        el('button', { type: 'button', class: 'btn ghost', text: 'Salin pautan', onclick: async function () { Jom.toast(await Jom.copyText(url) ? 'Pautan ' + a.name + ' disalin.' : 'Gagal menyalin.', false); } }),
        el('button', { type: 'button', class: 'btn danger', text: 'Buang', onclick: async function () {
          if (!this.classList.contains('armed')) { this.classList.add('armed'); this.textContent = 'Pasti?'; return; }
          try { apply(await Jom.api({ action: 'admin_remove', t: SLUG, name: a.name })); openAccess(); Jom.toast(a.name + ' dibuang.'); } catch (e) { showErr(e.message); }
        } })
      ]);
    })));
    if (KNOWN) {
      var an = el('input', { type: 'text', placeholder: 'cth. zafri', maxlength: 20, autocapitalize: 'none', spellcheck: 'false', 'aria-label': 'Nama admin' });
      var ak = el('input', { type: 'text', placeholder: 'Kunci untuk admin ini', maxlength: 60, autocomplete: 'off', 'aria-label': 'Kunci admin' });
      var addBtn = el('button', { type: 'button', class: 'btn', text: 'Tambah admin', onclick: async function () {
        try {
          apply(await Jom.api({ action: 'admin_add', t: SLUG, name: an.value, admin_key: ak.value }));
          var name = an.value.trim().toLowerCase();
          openAccess();
          Jom.toast('Admin ' + name + ' ditambah. Beri pautan dan kuncinya kepada ' + name + '.');
        } catch (e) { showErr(e.message); }
      } });
      box.appendChild(el('div', { class: 'inline-form', style: 'margin-bottom:6px' }, [an, ak, addBtn]));
      box.appendChild(el('p', { class: 'hint', style: 'margin:0', text: 'Nama yang sudah ada akan mendapat kunci baharu.' }));
    }

    // Danger zone
    var conf = el('input', { type: 'text', placeholder: TRIP.title, 'aria-label': 'Taip nama trip untuk memadam' });
    var delBtn = el('button', { type: 'button', class: 'btn danger', text: 'Padam trip' });
    delBtn.addEventListener('click', async function () {
      try {
        await Jom.api({ action: 'delete', t: SLUG, confirm: conf.value });
        location.href = BASE;
      } catch (e) { showErr(e.message); }
    });
    box.appendChild(el('details', { style: 'margin-top:22px;border-top:1px solid var(--line);padding-top:14px' }, [
      el('summary', { style: 'cursor:pointer;color:var(--out);font-weight:700', text: 'Padam trip ini' }),
      el('p', { class: 'hint', style: 'margin:10px 0', text: 'Trip ini akan dipadam untuk semua orang. Taip nama trip untuk mengesahkan.' }),
      el('div', { class: 'inline-form' }, [conf, delBtn])
    ]));
    var foot = clear($('dlgFoot'));
    foot.appendChild(el('span', { class: 'sp' }));
    foot.appendChild(el('button', { type: 'button', class: 'btn', 'data-close': '1', text: 'Selesai' }));
    if (!dlg.open) dlg.showModal();
  }
  // ---------- buttons ----------
  document.querySelector('main').addEventListener('click', function (ev) {
    var b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.add) openForm(b.dataset.add, null);
    else if (b.dataset.do === 'editTrip') openForm('trip', null);
    else if (b.dataset.do === 'access') openAccess();
    else if (b.dataset.do === 'upload') openUpload();
    else if (b.dataset.do === 'copyFull') copyFull(b);
    else if (b.dataset.copy) copySection(b);
  });

  // ---------- copy for WhatsApp (*bold*) ----------
  var COPY_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
  var CHECK_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
  document.querySelectorAll('button.copy').forEach(function (b) { b.innerHTML = COPY_ICON; });
  function link() { return location.origin + BASE + SLUG; }
  function headLines() {
    var t = TRIP, out = ['*' + t.title + '*'];
    if (t.tagline) out.push(t.tagline);
    if (t.start) out.push('*Tarikh:* ' + dateRange(t.start, t.end));
    if (t.destination) out.push('*Destinasi:* ' + t.destination);
    if (t.meet) out.push('*Berkumpul:* ' + t.meet);
    if (t.contact) out.push('*Hubungi:* ' + t.contact);
    return out;
  }
  var COPIERS = {
    overview: function () {
      var out = headLines();
      if (TRIP.summary) out.push('', TRIP.summary);
      var n = TRIP.hide_notes ? [] : noteLines(TRIP.notes);
      if (n.length) { out.push('', '*Catatan*'); n.forEach(function (x) { out.push('• ' + x); }); }
      return out;
    },
    plan: function () {
      var out = ['*' + TRIP.title + ' – Tentatif*'];
      document.querySelectorAll('#planBody .day').forEach(function (d) {
        out.push('', '*' + d.querySelector('h3').textContent.replace(/^(Hari \d+)/, '$1 · ') + '*');
        d.querySelectorAll('tr').forEach(function (tr) {
          var tds = tr.querySelectorAll('td');
          var what = Jom.plain(tds[1].firstChild), sub = Array.from(tds[1].querySelectorAll('.sub')).map(Jom.plain);
          out.push((tds[0].textContent ? tds[0].textContent + ' – ' : '• ') + what + (sub[0] ? ' (' + sub[0] + ')' : ''));
        });
      });
      return out;
    },
    members: function () {
      var g = byStatus('going'), m = byStatus('maybe');
      var out = ['*' + TRIP.title + ' – Ahli*', '*Sah ikut (' + g.length + ')*'];
      g.forEach(function (x, i) { out.push((i + 1) + '. ' + x.name + (x.role ? ' (' + x.role + ')' : '')); });
      if (m.length) { out.push('', '*Belum pasti (' + m.length + ')*'); m.forEach(function (x, i) { out.push((i + 1) + '. ' + x.name); }); }
      return out;
    },
    cars: function () {
      var out = ['*' + TRIP.title + ' – Kenderaan*'];
      var riders = TRIP.members.filter(function (m) { return m.status !== 'out'; });
      (TRIP.cars || []).forEach(function (c) {
        var inCar = riders.filter(function (m) { return m.car === c.id; });
        inCar.sort(function (x, y) { return (x.id === c.driver ? -1 : 0) - (y.id === c.driver ? -1 : 0); });
        out.push('', '*' + c.name + '* (' + inCar.length + '/' + (c.seats || '?') + ')');
        if (c.from || c.time) out.push('Bertolak: ' + [c.from, c.time].filter(Boolean).join(', '));
        inCar.forEach(function (m, i) { out.push((i + 1) + '. ' + m.name + (m.id === c.driver ? ' (pemandu)' : '')); });
      });
      var none = riders.filter(function (m) { return !carOf(m); });
      if (none.length) out.push('', '*Belum ada kenderaan:* ' + none.map(function (m) { return m.name; }).join(', '));
      return out;
    },
    gear: function () {
      var g = TRIP.gear.filter(function (x) { return x.kind !== 'personal'; }), p = TRIP.gear.filter(function (x) { return x.kind === 'personal'; });
      var out = ['*' + TRIP.title + ' – Barang dibawa*'];
      if (p.length) { out.push('', '*Bawa sendiri*'); p.forEach(function (x) { out.push('• ' + x.item + (x.qty ? ' × ' + x.qty : '')); }); }
      if (g.length) { out.push('', '*Peralatan bersama*'); g.forEach(function (x) { out.push('• ' + x.item + (x.qty ? ' × ' + x.qty : '') + ' – ' + (x.who || 'belum ditetapkan')); }); }
      return out;
    },
    budget: function () {
      var out = ['*' + TRIP.title + ' – Bajet*', ''];
      TRIP.budget.forEach(function (c) { out.push('• ' + c.item + (c.day ? ' (' + fmtLong(c.day) + ')' : '') + ': ' + money(c.amount) + (c.per === 'person' ? ' seorang' : '')); });
      out.push('');
      Array.from(document.querySelectorAll('#budStats .stat')).forEach(function (s) { out.push('*' + s.querySelector('small').textContent + ':* ' + s.querySelector('b').textContent); });
      return out;
    }
  };
  // Admin only: everyone going / maybe with age, date of birth and OKU status, as plain text.
  function fullMemberLines() {
    var ref = TRIP.start ? fmtDate(TRIP.start) : 'hari ini';
    var out = ['*' + TRIP.title + ' – Senarai ahli*', 'Umur pada ' + ref + '.'];
    function line(m, i) {
      var a = ageOf(m), bits = [];
      if (a !== null) bits.push(a + ' tahun' + (a < CHILD_UNDER ? ' (kanak-kanak)' : a >= SENIOR_FROM ? ' (warga emas)' : ''));
      else bits.push('umur tidak diketahui');
      if (m.dob) bits.push('lahir ' + fmtDate(m.dob));
      if (m.oku) bits.push('OKU' + (m.oku_note ? ': ' + m.oku_note : ''));
      if (m.role) bits.push(m.role);
      return (i + 1) + '. ' + m.name + ' – ' + bits.join(' – ');
    }
    var g = byStatus('going'), mb = byStatus('maybe');
    out.push('', '*Sah ikut (' + g.length + ')*');
    g.forEach(function (m, i) { out.push(line(m, i)); });
    if (mb.length) { out.push('', '*Belum pasti (' + mb.length + ')*'); mb.forEach(function (m, i) { out.push(line(m, i)); }); }
    var ages = g.map(ageOf).filter(function (a) { return a !== null; });
    var kids = ages.filter(function (a) { return a < CHILD_UNDER; }).length, old = ages.filter(function (a) { return a >= SENIOR_FROM; }).length;
    var sum = [g.length + ' sah ikut', kids + ' kanak-kanak', (ages.length - kids - old) + ' dewasa', old + ' warga emas',
      g.filter(function (m) { return m.oku; }).length + ' OKU'];
    if (ages.length < g.length) sum.push((g.length - ages.length) + ' tiada tarikh lahir');
    out.push('', '*Ringkasan:* ' + sum.join(' · '));
    return out;
  }
  async function copyFull(btn) {
    var ok = await Jom.copyText(fullMemberLines().join('\n'));
    Jom.toast(ok ? 'Senarai penuh disalin.' : 'Gagal menyalin.', !ok);
  }

  async function copySection(btn) {
    var lines = COPIERS[btn.dataset.copy]().concat(['', link()]);
    var ok = await Jom.copyText(lines.join('\n'));
    btn.innerHTML = ok ? CHECK_ICON : COPY_ICON;
    btn.classList.toggle('ok', ok);
    Jom.toast(ok ? 'Disalin. Tampal di WhatsApp.' : 'Gagal menyalin.', !ok);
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
    var b = el('button', { type: 'button', class: 'tog', title: 'Tunjuk / sembunyi' });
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
    history.replaceState(null, '', BASE + SLUG + location.search.replace(/[?&]new=1/, '').replace(/^&/, '?'));
    if (CAN_EDIT) openForm('trip', null);
  }
  // Pick up changes made by others (not while a dialog is open).
  setInterval(async function () {
    if (document.hidden || dlg.open) return;
    try {
      var res = await fetch(BASE + 'data.php?t=' + encodeURIComponent(SLUG), { cache: 'no-store', credentials: 'same-origin' });
      var d = await res.json();
      if (d.ok && d.trip.updated !== TRIP.updated) { ROLE = d.role; apply(d); }
    } catch (e) {}
  }, 30000);
})();
