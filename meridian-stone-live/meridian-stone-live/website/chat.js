/* Meridian & Stone live chat widget. Needs window.MS_API (set in config.js). */
(() => {
  const API = (window.MS_API || '').replace(/\/$/, '');
  if (!API) return;
  const KEY = 'ms_chat';
  let st = {}; try { st = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) {}
  const save = () => { try { localStorage.setItem(KEY, JSON.stringify(st)); } catch (e) {} };
  let last = 0, timer = null, ctx = {};
  const box = document.createElement('div'); box.className = 'mschat';
  box.innerHTML = '<button class="mschat__fab" aria-label="Chat with us">Chat</button>' +
    '<div class="mschat__panel" hidden><div class="mschat__head"><span>Chat with the desk</span><button class="mschat__x" aria-label="Close">&times;</button></div>' +
    '<div class="mschat__msgs"></div>' +
    '<form class="mschat__start"><p class="mschat__ctx"></p><input name="name" placeholder="Your name" required><input name="email" type="email" placeholder="Your email" required><textarea name="message" rows="2" placeholder="How can we help?" required></textarea><button class="btn btn--brass btn--sm">Start chat</button></form>' +
    '<form class="mschat__send" hidden><input name="message" placeholder="Type a message…" autocomplete="off" required><button class="btn btn--brass btn--sm">Send</button></form></div>';
  document.body.appendChild(box);
  const $ = s => box.querySelector(s), panel = $('.mschat__panel');
  const post = (p, d) => fetch(API + p, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(d)});
  const add = m => { const d = document.createElement('div'); d.className = 'mschat__m ' + m.sender; d.textContent = m.body; $('.mschat__msgs').appendChild(d); $('.mschat__msgs').scrollTop = 1e9; };
  function show(){ const live = !!st.token; $('.mschat__start').hidden = live; $('.mschat__send').hidden = !live; $('.mschat__ctx').textContent = ctx.title ? 'About: ' + ctx.title : ''; }
  async function poll(){
    if (!st.token) return;
    try {
      const r = await fetch(`${API}/api/public/chat/${st.token}?after=${last}`);
      if (r.status === 404) { st = {}; save(); show(); return; }
      (await r.json()).forEach(m => { last = Math.max(last, m.id); add(m); });
    } catch (e) {}
  }
  function open(c){ if (c) ctx = c; panel.hidden = false; show(); clearInterval(timer); timer = setInterval(poll, 3000); poll(); }
  $('.mschat__fab').onclick = () => open();
  $('.mschat__x').onclick = () => { panel.hidden = true; clearInterval(timer); };
  $('.mschat__start').onsubmit = async e => {
    e.preventDefault();
    const f = Object.fromEntries(new FormData(e.target));
    const r = await post('/api/public/chat', {...f, property_ref: ctx.ref || '', property_title: ctx.title || ''});
    if (!r.ok) return;
    st.token = (await r.json()).token; save(); last = 0; $('.mschat__msgs').innerHTML = ''; show(); poll();
  };
  $('.mschat__send').onsubmit = async e => {
    e.preventDefault();
    const i = e.target.message, v = i.value.trim();
    if (!v) return;
    i.value = ''; await post('/api/public/chat/' + st.token, {message: v}); poll();
  };
  window.MSChat = {open};
})();
