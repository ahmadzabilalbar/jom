var cf = document.getElementById('createForm');
if (cf) cf.addEventListener('submit', async function (ev) {
  ev.preventDefault();
  var btn = cf.querySelector('button');
  btn.disabled = true;
  try {
    var r = await Jom.api({ action: 'create', title: cf.elements.title.value });
    location.href = './?t=' + encodeURIComponent(r.slug) + '&new=1';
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
    await Jom.api({ action: 'unlock', key: kf.elements.key.value }, { noPrompt: true });
    location.reload();
  } catch (e) {
    Jom.toast(e.message, true);
    btn.disabled = false;
  }
});
