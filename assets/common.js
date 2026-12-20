// Shared helpers: API calls, toast, clipboard, sign-out.
var Jom = (function () {
  async function api(body) {
    var res = await fetch('data.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
      credentials: 'same-origin'
    });
    var data;
    try { data = await res.json(); } catch (e) { throw new Error('Unexpected server reply (HTTP ' + res.status + ').'); }
    if (!data.ok) {
      var err = new Error(data.error || 'Something went wrong.');
      err.status = res.status;
      throw err;
    }
    return data;
  }

  var toastTimer;
  function toast(msg, bad) {
    var t = document.getElementById('toast');
    if (!t) return;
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
    location.href = './';
  });

  return { api: api, toast: toast, copyText: copyText, el: el };
})();
