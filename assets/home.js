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
