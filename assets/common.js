// Shared helpers: API calls, toast, clipboard, sign-out.
var Jom = (function () {
  function Cancelled() { this.message = 'Dibatalkan.'; this.cancelled = true; }

  async function post(body) {
    var res = await fetch(BASE + 'data.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
      credentials: 'same-origin'
    });
    var data;
    try { data = await res.json(); } catch (e) { throw new Error('Respons pelayan tidak dijangka (HTTP ' + res.status + ').'); }
    data.status = res.status;
    return data;
  }

  // Like uumit-csr: when a change needs the key, ask for it (up to 3 tries).
  // A correct key is remembered by this browser (cookie), so it is asked only once.
  async function api(body, opts) {
    var data = await post(body);
    for (var i = 0; data.need_key && !(opts && opts.noPrompt) && i < 3; i++) {
      var k = window.prompt(i ? 'Kunci salah. Cuba lagi:' : 'Masukkan kunci untuk kemas kini:', '');
      if (k === null || k.trim() === '') throw new Cancelled();
      // On a trip opened with ?<trip admin>, the key is that admin's own.
      var who = window.ADMIN_AS ? { as: ADMIN_AS, t: body.t || (window.TRIP && TRIP.slug) } : {};
      data = await post(Object.assign({ key: k.trim() }, who, body));
      if (data.status === 403 && data.error === 'Kunci salah') data.need_key = true;
      else if (data.ok) data.unlocked = true;
    }
    if (!data.ok) {
      var err = new Error(data.error || 'Ralat berlaku.');
      err.status = data.status;
      throw err;
    }
    return data;
  }

  var toastTimer;
  function toast(msg, bad) {
    var t = document.getElementById('toast');
    if (!t || (bad && msg === 'Dibatalkan.')) return;
    t.textContent = msg;
    t.className = bad ? 'bad' : '';
    t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.hidden = true; }, bad ? 5000 : 2200);
  }

  async function copyText(text) {
    try {
      if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(text); return true; }
    } catch (e) {}
    var ta = document.createElement('textarea');
    ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) {}
    ta.remove();
    return ok;
  }

  function el(tag, attrs, kids) {
    var x = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      var v = attrs[k];
      if (v == null || v === false) return;
      if (k === 'text') x.textContent = v;
      else if (k === 'class') x.className = v;
      else if (k.slice(0, 2) === 'on') x.addEventListener(k.slice(2), v);
      else x.setAttribute(k, v === true ? '' : v);
    });
    (kids || []).forEach(function (c) { if (c != null) x.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return x;
  }

  var lo = document.getElementById('logoutBtn');
  if (lo) lo.addEventListener('click', async function () {
    try { await api({ action: 'logout' }); } catch (e) {}
    location.href = BASE;
  });

  return { api: api, toast: toast, copyText: copyText, el: el };
})();
