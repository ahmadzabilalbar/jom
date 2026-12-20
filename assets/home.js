var cf = document.getElementById('createForm');
if (cf) cf.addEventListener('submit', async function (ev) {
  ev.preventDefault();
  var btn = cf.querySelector('button');
  btn.disabled = true;
  try {
    var r = await Jom.api({ action: 'create', title: cf.elements.title.value });
    location.href = BASE + r.slug + '?new=1';
  } catch (e) {
    Jom.toast(e.message, true);
    btn.disabled = false;
  }
});

var kf = document.getElementById('keyForm');
if (kf) kf.addEventListener('submit', async function (ev) {
  ev.preventDefault();
  var btn = kf.querySelector('button');
  btn.disabled = true;
  try {
    var who = window.KEY_FOR && KEY_FOR.as ? { t: KEY_FOR.t, as: KEY_FOR.as } : {};
    await Jom.api(Object.assign({ action: 'unlock', key: kf.elements.key.value }, who), { noPrompt: true });
    location.reload();
  } catch (e) {
    Jom.toast(e.message, true);
    btn.disabled = false;
  }
});
