/* Meridian & Stone "Make an offer" form. Needs window.MS_API (set in config.js). */
(() => {
  const API = (window.MS_API || '').replace(/\/$/, '');
  if (!API) return;
  const dlg = document.createElement('dialog'); dlg.className = 'msoffer';
  dlg.innerHTML = '<form method="dialog"><h3>Make an offer</h3><p class="msoffer__ctx"></p>' +
    '<label>Your name<input name="name" required></label><label>Email<input name="email" type="email" required></label>' +
    '<label>Phone<input name="phone"></label><label>Your offer (USD)<input name="amount" type="number" min="1" step="1000" required></label>' +
    '<label>Message (optional)<textarea name="message" rows="3"></textarea></label>' +
    '<p class="msoffer__note">Offers are subject to contract and are passed to the owner. We will confirm by email.</p><p class="msoffer__status"></p>' +
    '<div class="msoffer__actions"><button type="button" class="btn btn--ghost btn--sm" data-x>Cancel</button><button class="btn btn--brass btn--sm">Send offer</button></div></form>';
  document.body.appendChild(dlg);
  let ctx = {}; const f = dlg.querySelector('form'), st = dlg.querySelector('.msoffer__status');
  dlg.querySelector('[data-x]').onclick = () => dlg.close();
  f.onsubmit = async e => {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(f));
    try {
      const r = await fetch(API + '/api/public/offers', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({...d, property_ref: ctx.ref || '', property_title: ctx.title || ''})});
      if (!r.ok) throw new Error(r.status);
      st.textContent = 'Thank you. Your offer has been sent and we have emailed you a confirmation.'; f.reset();
      setTimeout(() => dlg.close(), 2500);
    } catch (x) { st.textContent = 'Sorry, we could not send your offer. Please try again.'; }
  };
  window.MSOffer = {open(c) { ctx = c || {}; dlg.querySelector('.msoffer__ctx').textContent = ctx.title ? 'For: ' + ctx.title : ''; st.textContent = ''; dlg.showModal(); }};
})();
