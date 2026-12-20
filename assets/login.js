(function () {
  function showErr(form, msg) {
    var box = form.querySelector('.err-msg');
    box.textContent = msg || '';
    box.hidden = !msg;
  }

  var form = document.getElementById('authForm');
  if (form) {
    var mode = 'login';
    var tabs = document.querySelectorAll('.tabs button');
    function setMode(m) {
      mode = m;
      tabs.forEach(function (b) { b.setAttribute('aria-selected', String(b.dataset.mode === m)); });
      form.querySelectorAll('.reg').forEach(function (x) { x.hidden = m !== 'register'; });
      form.elements.name.required = m === 'register';
      if (form.elements.code) form.elements.code.required = m === 'register';
      form.elements.password.autocomplete = m === 'register' ? 'new-password' : 'current-password';
      form.elements.password.minLength = m === 'register' ? 8 : 0;
      form.querySelector('button[type=submit]').textContent = m === 'register' ? 'Daftar akaun' : 'Log masuk';
      showErr(form, '');
    }
    tabs.forEach(function (b) { b.addEventListener('click', function () { setMode(b.dataset.mode); }); });
    form.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      var btn = form.querySelector('button[type=submit]');
      btn.disabled = true;
      showErr(form, '');
      try {
        await Jom.api({
          action: mode,
          username: form.elements.username.value,
          password: form.elements.password.value,
          name: form.elements.name.value,
          code: form.elements.code ? form.elements.code.value : ''
        });
        location.href = form.dataset.next || './';
      } catch (e) {
        showErr(form, e.message);
        btn.disabled = false;
      }
    });
  }

  var pw = document.getElementById('pwForm');
  if (pw) pw.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    var btn = pw.querySelector('button');
    btn.disabled = true;
    showErr(pw, '');
    try {
      await Jom.api({ action: 'password', current: pw.elements.current.value, password: pw.elements.password.value });
      pw.reset();
      Jom.toast('Kata laluan ditukar.');
    } catch (e) {
      showErr(pw, e.message);
    }
    btn.disabled = false;
  });
})();
