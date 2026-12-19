const API_BASE = "http://localhost:8000"; // INTEGRATION: e.g. "https://YOUR-API-DOMAIN" (empty = demo mode)
const $ = (s) => document.querySelector(s);
const esc = (s) =>
  String(s ?? "").replace(
    /[&<>"]/g,
    (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c],
  );
const money = (n) => "$" + Number(n || 0).toLocaleString("en-US");
const PS = ["available", "under offer", "sold", "draft", "archived"];

const M = {
  properties: {
    t: "Residences",
    cols: ["title", "city", "type", "beds", "price", "tag", "status"],
    f: [
      ["title", "Title"],
      ["city", "City"],
      ["region", "Region / country"],
      ["type", "Type", "sel", ["villa", "penthouse", "estate", "cabin", "apartment"]],
      ["price", "Price (USD)", "num"],
      ["beds", "Bedrooms", "num"],
      ["baths", "Bathrooms", "num"],
      ["size_sqft", "Size (sq ft)", "num"],
      ["year_built", "Year built", "num"],
      ["tag", "Homepage tag", "sel", ["", "Featured", "New"]],
      ["status", "Status", "sel", PS],
      ["agent", "Agent"],
      ["map_query", "Map search text"],
      ["images", "Image URLs (one per line)", "lines"],
      ["amenities", "Amenities (one per line)", "lines"],
      ["description", "Description", "area"],
    ],
  },
  agents: {
    t: "Agents",
    cols: ["name", "role", "email", "phone"],
    f: [
      ["name", "Name"],
      ["role", "Role"],
      ["email", "Email"],
      ["phone", "Phone"],
    ],
  },
  journal: {
    t: "Journal",
    cols: ["title", "category", "author", "status"],
    f: [
      ["title", "Title"],
      ["category", "Category"],
      ["author", "Author"],
      ["status", "Status", "sel", ["draft", "published"]],
      ["excerpt", "Excerpt", "area"],
    ],
  },
  viewings: {
    t: "Private viewings",
    cols: ["name", "email", "phone", "property_title", "preferred_date", "status"],
    f: [
      ["name", "Name"],
      ["email", "Email"],
      ["phone", "Phone"],
      ["property_title", "Residence"],
      ["preferred_date", "Date", "date"],
      ["preferred_time", "Time", "time"],
      ["status", "Status", "sel", ["pending", "approved", "rejected", "rescheduled", "completed", "cancelled"]],
      ["message", "Customer message", "area"],
      ["admin_note", "Internal note", "area"],
    ],
  },
  submissions: {
  t: "Property submissions",
  cols: ["owner_name", "email", "property_title", "asking_price", "status"],
  f: [
    ["owner_name", "Owner"],
    ["email", "Email"],
    ["property_title", "Property"],
    ["location", "Location"],
    ["asking_price", "Asking price", "num"],
    ["status", "Status", "sel", ["pending", "approved", "rejected"]],
    ["images", "Uploaded photos", "imgs"],
    ["description", "Description", "area"],
  ],
},
  enquiries: {
    t: "Enquiries",
    cols: ["name", "email", "message", "status"],
    f: [
      ["name", "Name"],
      ["email", "Email"],
      ["message", "Message", "area"],
      ["status", "Status", "sel", ["new", "replied", "closed"]],
    ],
  },
  offers: {
    t: "Offers",
    cols: ["property_title", "name", "amount", "status", "created_at"],
    f: [
      ["property_title", "Residence"],
      ["name", "Buyer"],
      ["email", "Email"],
      ["phone", "Phone"],
      ["amount", "Offer (USD)", "num"],
      ["status", "Status", "sel", ["new", "countered", "accepted", "declined", "withdrawn"]],
      ["counter_amount", "Counter-offer (USD)", "num"],
      ["message", "Buyer message", "area"],
      ["admin_note", "Internal note", "area"],
    ],
  },
  subscribers: {
    t: "Quiet List",
    cols: ["email", "created_at"],
    f: [["email", "Email"]],
  },
};

let me = { role: "super_admin", perms: ["*"] }; // replaced by the signed-in account
const can = (k) => k === "dashboard" || k === "account" || me.perms.includes("*") || me.perms.includes(k);
const NAV = [
  ["Overview", [["dashboard", "Dashboard"]]],
  [
    "Catalogue",
    [
      ["properties", "Residences"],
      ["agents", "Agents"],
      ["journal", "Journal"],
    ],
  ],
  [
    "Inbox",
    [
      ["viewings", "Viewings"],
      ["submissions", "Submissions"],
      ["enquiries", "Enquiries"],
      ["subscribers", "Quiet List"],
      ["offers", "Offers"],
      ["chat", "Live chat"],
    ],
  ],
  [
    "Website",
    [
      ["content", "Site content"],
      ["deploy", "Go-live guide"],
      ["staff", "Staff"],
      ["account", "Account"],
    ],
  ],
];

const SITE = [
  ["hero_headline", "Hero headline"],
  ["hero_subtext", "Hero subtext", "area"],
  ["stat_years", "Years in private brokerage"],
  ["stat_closed", "Residences closed"],
  ["stat_value", "Transaction value (USD billions)"],
  ["stat_referral", "Client referral rate (%)"],
];

const seed = {
  properties: [
    { id: 1, title: "The Glasshouse", city: "Malibu", region: "California", type: "villa", price: 8250000, beds: 5, baths: 6, size_sqft: 6200, year_built: 2021, tag: "Featured", status: "available", images: [], amenities: [] },
    { id: 2, title: "Aldbury Manor", city: "Cotswolds", region: "England", type: "estate", price: 12500000, beds: 8, baths: 9, size_sqft: 11400, year_built: 1897, tag: "Featured", status: "available", images: [], amenities: [] },
  ],
  agents: [
    {
      id: 1,
      name: "Elena Marsh",
      role: "Principal Broker",
      email: "elena@meridianandstone.com",
      phone: "+1 310 555 0142",
    },
    {
      id: 2,
      name: "James Hale",
      role: "Senior Advisor, Europe",
      email: "james@meridianandstone.com",
      phone: "+44 20 5550 0188",
    },
  ],
  journal: [
    {
      id: 1,
      title: "Why quiet listings sell first",
      category: "Market",
      author: "Elena Marsh",
      status: "published",
      excerpt: "Off-market sales explained.",
    },
    {
      id: 2,
      title: "Coastal architecture in 2027",
      category: "Design",
      author: "James Hale",
      status: "draft",
      excerpt: "",
    },
  ],
  viewings: [
    { id: 1, name: "A. Whitmore", email: "a.whitmore@example.com", phone: "07700 900123", property_title: "The Glasshouse", preferred_date: "2026-12-03", preferred_time: "10:30", status: "pending" },
    { id: 2, name: "L. Okafor", email: "l.okafor@example.com", phone: "07700 900456", property_title: "Villa Corallo", preferred_date: "2026-12-05", preferred_time: "14:00", status: "approved" },
  ],
  submissions: [
    {
      id: 1,
      owner_name: "R. Haldane",
      email: "r.haldane@example.com",
      property_title: "Lakeside Retreat",
      location: "Lake Como, Italy",
      asking_price: 5400000,
      status: "pending",
    },
  ],
  enquiries: [
    {
      id: 1,
      name: "S. Brandt",
      email: "s.brandt@example.com",
      message: "Do you represent land purchases on the Amalfi coast?",
      status: "new",
    },
  ],
  subscribers: [
    { id: 1, email: "j.price@example.com", created_at: "2026-11-20" },
    { id: 2, email: "m.chen@example.com", created_at: "2026-11-22" },
  ],
  site: {
    hero_headline: "Architecture, uncommonly placed.",
    hero_subtext:
      "A quiet collection of houses, land and coastline — represented, not merely listed.",
    stat_years: "27",
    stat_closed: "612",
    stat_value: "4.8",
    stat_referral: "98",
  },
};

let db = null,
  token = null,
  cur = "dashboard",
  qs = "";

try {
  token = sessionStorage.getItem("ms_auth");
} catch (e) {}

const setTok = (t) => {
  token = t;
  try {
    t
      ? sessionStorage.setItem("ms_auth", t)
      : sessionStorage.removeItem("ms_auth");
  } catch (e) {}
};

function toast(t) {
  const e = $("#toast");
  e.textContent = t;
  e.style.display = "block";
  setTimeout(() => (e.style.display = "none"), 3200);
}

async function call(method, path, body) {
  const r = await fetch(API_BASE + path, {
    method,
    headers: {
      "Content-Type": "application/json",
      Authorization: "Bearer " + token,
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  if (r.status === 401) {
    logout();
    throw new Error("401");
  }
  if (!r.ok) throw new Error(r.status);
  return r.json();
}

const persist = () => {
  if (!API_BASE)
    try {
      localStorage.setItem("ms_portal", JSON.stringify(db));
    } catch (e) {}
};

async function load() {
  if (API_BASE) {
    try {
      me = await call("GET", "/api/me");
      const keys = Object.keys(M).filter(can),
        res = await Promise.all(keys.map((k) => call("GET", "/api/" + k)));
      db = Object.fromEntries(Object.keys(M).map((k) => [k, []]));
      keys.forEach((k, i) => (db[k] = res[i]));
      db.site = await (await fetch(API_BASE + "/api/public/site")).json();
      db.activity = await call("GET", "/api/activity");
      db.favorites = await call("GET", "/api/favorites");
      db.chat = can("chat") ? await call("GET", "/api/chat") : [];
    } catch (e) {
      db = structuredClone(seed);
      Object.keys(M).forEach((k) => (db[k] = []));
      toast("Could not reach the API — check API_BASE");
    }
  } else {
    try {
      db = JSON.parse(localStorage.getItem("ms_portal"));
    } catch (e) {}
    if (!db) db = structuredClone(seed);
    db.offers = db.offers || [];
  }
  render();
}

async function save(m, item) {
  if (API_BASE) {
    try {
      item.id
        ? await call("PUT", `/api/${m}/${item.id}`, item)
        : await call("POST", "/api/" + m, item);
    } catch (e) {
      toast("Save failed");
    }
    return load();
  }
  if (item.id)
    Object.assign(
      db[m].find((x) => x.id == item.id),
      item,
    );
  else {
    item.id = Date.now();
    item.created_at = new Date().toISOString();
    db[m].unshift(item);
  }
  persist();
  render();
}

async function del(m, id) {
  if (!confirm("Delete this record? This cannot be undone.")) return;
  if (API_BASE) {
    try {
      await call("DELETE", `/api/${m}/${id}`);
    } catch (e) {
      toast("Delete failed");
    }
    return load();
  }
  db[m] = db[m].filter((x) => x.id != id);
  persist();
  render();
}

async function approve(id) {
  const s = db.submissions.find((x) => x.id == id);
  await save("properties", {
    title: s.property_title,
    city: s.location,
    type: s.type || "estate",
    beds: s.beds || 0,
    baths: s.baths || 0,
    size_sqft: s.size_sqft || 0,
    description: s.description || "",
    price: s.asking_price,
    tag: "",
    status: "draft",
  });
  await save("submissions", { ...s, status: "approved" });
  toast("Added to Residences as a draft");
}

async function saveSite() {
  const v = {};
  SITE.forEach((f) => (v[f[0]] = $("#s_" + f[0]).value));
  if (API_BASE) {
    try {
      await call("PUT", "/api/site", v);
    } catch (e) {
      return toast("Save failed");
    }
  }
  db.site = v;
  persist();
  toast("Site content saved");
}

const isNew = (r) => ["new", "pending"].includes(r.status);

const tagCls = (s) =>
  ({
    available: "g",
    confirmed: "g",
    published: "g",
    approved: "g",
    completed: "g",
    replied: "g",
    sold: "r",
    cancelled: "r",
    rejected: "r",
    draft: "y",
    new: "y",
    pending: "y",
    rescheduled: "y",
    accepted: "g",
    countered: "y",
    declined: "r",
    withdrawn: "r",
    "under offer": "y",
  })[s] || "";

const lab = (m, c) =>
  (M[m].f.find((x) => x[0] === c) || [0, c === "created_at" ? "Joined" : c])[1];

function cell(c, r) {
  const v = r[c];
  if (["price", "asking_price", "amount", "counter_amount"].includes(c)) return money(v);
  if (c === "status") return `<span class="tag ${tagCls(v)}">${esc(v)}</span>`;
  if (c === "preferred_date")
    return esc(String(v || "").slice(0, 10) + (r.preferred_time ? " · " + String(r.preferred_time).slice(0, 5) : ""));
  if (c === "created_at") return esc(String(v || "").slice(0, 10));
  if (c === "title" && r.featured) return esc(v) + " ★";
  return esc(v);
}

function fillTbl() {
  const m = M[cur];
  if (!m) return;
  const rows = (db[cur] || []).filter((r) =>
    JSON.stringify(r).toLowerCase().includes(qs.toLowerCase()),
  );
  $("#tbl").innerHTML =
    "<tr>" +
    m.cols.map((c) => `<th>${esc(lab(cur, c))}</th>`).join("") +
    "<th></th></tr>" +
    (rows.length
      ? rows
          .map(
            (r) =>
              "<tr>" +
              m.cols.map((c) => `<td>${cell(c, r)}</td>`).join("") +
              `<td style="text-align:right">${actions(r)}<button class="btn alt" onclick="openForm(${r.id})">Edit</button> <button class="btn alt" onclick="del('${cur}',${r.id})">Delete</button></td></tr>`,
          )
          .join("")
      : `<tr><td colspan="${m.cols.length + 1}" style="color:var(--mu)">No records yet.</td></tr>`);
}

function showMod() {
  $("#mod").innerHTML = `<h2>${M[cur].t}</h2><p class="sub">Manage what appears on, and arrives from, your website.</p><div class="bar"><input id="qs" class="srch" placeholder="Search…" oninput="qs=this.value;fillTbl()"><button class="btn" onclick="openForm()">+ Add</button>${cur === "subscribers" ? `<button class="btn alt" onclick="copyEmails()">Copy emails</button>` : ""}</div><div class="wrap"><table id="tbl"></table></div>`;
}

function render() {
  const P = db.properties,
    live = P.filter((p) => p.status === "available");
  $("#cards").innerHTML = [
    [live.length, "Live residences", "properties"],
    [db.submissions.filter(isNew).length, "Pending submissions", "submissions"],
    [db.viewings.filter(isNew).length, "New viewing requests", "viewings"],
    [db.enquiries.filter(isNew).length, "New enquiries", "enquiries"],
    [(db.offers || []).filter(isNew).length, "New offers", "offers"],
    [db.subscribers.length, "Quiet List subscribers", "subscribers"],
    [(db.favorites || {}).total || 0, "Residences saved by visitors", "properties"],
    [(db.chat || []).reduce((n, t) => n + Number(t.admin_unread), 0), "Unread chats", "chat"],
    [money(live.reduce((a, p) => a + Number(p.price), 0)), "Live portfolio value", "properties"],
  ]
    .filter((c) => can(c[2]))
    .map((c) => `<div class="card"><div class="num">${esc(c[0])}</div><div class="lbl">${c[1]}</div></div>`)
    .join("");

  const todo = [
    ["viewings", "viewing request", (r) => `${r.name} — ${r.property_title}`],
    [
      "submissions",
      "property submission",
      (r) => `${r.owner_name} — ${r.property_title}`,
    ],
    [
      "enquiries",
      "enquiry",
      (r) => `${r.name}: ${String(r.message).slice(0, 50)}`,
    ],
    ["offers", "offer", (r) => `${r.name} offered ${money(r.amount)} for ${r.property_title}`],
  ].flatMap(([k, n, f]) =>
    db[k]
      .filter(isNew)
      .map(
        (r) =>
          `<tr><td><span class="tag y">${n}</span></td><td>${esc(f(r))}</td><td><a href="#${k}" style="color:var(--gold)">Open</a></td></tr>`,
      ),
  );
  $("#todo").innerHTML = todo.length
    ? todo.join("")
    : `<tr><td style="color:var(--mu)">You are all caught up.</td></tr>`;

  $("#sf").innerHTML =
    SITE.map(
      (f) =>
        `<label>${f[1]}</label>${f[2] === "area" ? `<textarea id="s_${f[0]}" rows="3"></textarea>` : `<input id="s_${f[0]}">`}`,
    ).join("") +
    `<button class="btn" style="margin-top:16px" onclick="saveSite()">Save changes</button>`;
  SITE.forEach((f) => ($("#s_" + f[0]).value = db.site[f[0]] ?? ""));

  $("#activity").innerHTML = (db.activity || []).length
    ? db.activity.map((a) => `<tr><td><span class="tag ${a.actor === "website" ? "g" : ""}">${esc(a.actor)}</span></td><td>${esc(a.action)} ${esc(a.entity)}</td><td class="lbl">${esc(String(a.created_at).replace("T", " ").slice(0, 16))}</td></tr>`).join("")
    : `<tr><td class="lbl">No activity yet.</td></tr>`;
  $("#faves").innerHTML = ((db.favorites || {}).top || []).length
    ? db.favorites.top.map((f) => `<tr><td>${esc(f.property_title)}</td><td><span class="tag g">${f.saves} saved</span></td><td class="lbl">${esc(String(f.last_saved).slice(0, 16))}</td></tr>`).join("")
    : `<tr><td class="lbl">Nothing saved yet. Visitors' favourites will appear here.</td></tr>`;
  nav();
  fillTbl();
}

function nav() {
  const bd = {
    viewings: db ? db.viewings.filter(isNew).length : 0,
    submissions: db ? db.submissions.filter(isNew).length : 0,
    enquiries: db ? db.enquiries.filter(isNew).length : 0,
    chat: db && db.chat ? db.chat.reduce((n, t) => n + Number(t.admin_unread), 0) : 0,
    offers: db ? (db.offers || []).filter(isNew).length : 0,
  };
  $("#nav").innerHTML = NAV.map(([g, items]) => [g, items.filter(([k]) => can(k))]).filter(([, its]) => its.length).map(
    ([g, items]) =>
      `<small>${g}</small>` +
      items
        .map(
          ([k, n]) =>
            `<a href="#${k}" class="${k === cur ? "on" : ""}">${n}${bd[k] ? `<span class="bd">${bd[k]}</span>` : ""}</a>`,
        )
        .join(""),
  ).join("");
}

function copyEmails() {
  const t = db.subscribers.map((s) => s.email).join(", ");
  (navigator.clipboard
    ? navigator.clipboard.writeText(t)
    : Promise.reject()
  ).then(
    () => toast("Emails copied"),
    () => toast("Copy blocked — select manually"),
  );
}

const dlg = document.createElement("dialog");
document.body.appendChild(dlg);

function openForm(id) {
  const m = M[cur],
    r = id ? db[cur].find((x) => x.id == id) : {};
  dlg.innerHTML =
    `<h3 style="margin-top:0">${id ? "Edit" : "Add"} · ${m.t}</h3>` +
    m.f
      .map(([k, l, t, o]) => {
        const v = r[k] ?? "",
          a = `id="f_${k}"`;
        if (t === "sel")
          return `<label>${l}</label><select ${a}>${o.map((x) => `<option ${x === (v || o[0]) ? "selected" : ""}>${x}</option>`).join("")}</select>`;
        if (t === "lines")
          return `<label>${l}</label><textarea ${a} rows="4">${esc(Array.isArray(v) ? v.join("\n") : v)}</textarea>`;
        if (t === "imgs") {
          const urls = Array.isArray(v) ? v : (v ? [v] : []);
           return `<label>${l}</label><div style="display:flex;gap:8px;flex-wrap:wrap;margin:6px 0 12px">${urls.map(u => `<a href="${esc(u)}" target="_blank" rel="noopener"><img src="${esc(u)}" style="max-height:130px;border-radius:8px;border:1px solid var(--ln);cursor:zoom-in"></a>`).join("") || '<span class="lbl">No photos uploaded</span>'}</div>`;
          }
        if (t === "area")
          return `<label>${l}</label><textarea ${a} rows="3">${esc(v)}</textarea>`;
        if (t === "chk")
          return `<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" ${a} ${v ? "checked" : ""}> ${l}</label>`;
        return `<label>${l}</label><input ${a} type="${t === "num" ? "number" : t === "date" ? "date" : t === "time" ? "time" : "text"}" value="${esc(String(v).slice(0, 10) && t === "date" ? String(v).slice(0, 10) : v)}">`;
      })
      .join("") +
    `<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:18px"><button class="btn alt" onclick="dlg.close()">Cancel</button><button class="btn" onclick="submitForm(${id || 0})">Save</button></div>`;
  dlg.showModal();
}

function submitForm(id) {
  const item = id ? { id } : {};
 M[cur].f.forEach(([k, , t]) => {
  if (t === "imgs") return; // display-only
  const e = $("#f_" + k);
    item[k] =
      t === "chk"
        ? e.checked
        : t === "num"
          ? Number(e.value || 0)
          : t === "lines"
            ? e.value.split("\n").map((x) => x.trim()).filter(Boolean)
            : e.value;
  });
  const first = M[cur].f[0][0];
  if (!String(item[first]).trim())
    return toast("Please complete the first field");
  dlg.close();
  save(cur, item);
}

function actions(r) {
  if (cur === "offers" && ["new", "countered"].includes(r.status))
    return `<button class="btn" onclick="decideOffer(${r.id},'accepted')">Accept</button> <button class="btn alt" onclick="decideOffer(${r.id},'countered')">Counter</button> <button class="btn alt" onclick="decideOffer(${r.id},'declined')">Decline</button> `;
  if (cur === "submissions" && r.status === "pending")
    return `<button class="btn" onclick="decideSub(${r.id},'approved')">Approve</button> <button class="btn alt" onclick="decideSub(${r.id},'rejected')">Reject</button> `;
  if (cur === "viewings" && ["pending", "rescheduled"].includes(r.status))
    return `<button class="btn" onclick="decide(${r.id},'approved')">Approve</button> <button class="btn alt" onclick="decide(${r.id},'rejected')">Reject</button> <button class="btn alt" onclick="decide(${r.id},'rescheduled')">Reschedule</button> `;
  return "";
}

function decide(id, decision) {
  const v = db.viewings.find((x) => x.id == id);
  const verb = { approved: "Approve", rejected: "Decline", rescheduled: "Propose a new time for" }[decision];
  dlg.innerHTML =
    `<h3>${verb} this viewing</h3><p class="lbl">${esc(v.name)} · ${esc(v.property_title || "General enquiry")} · ${esc(v.email)}<br>The customer will be emailed automatically.</p>` +
    (decision === "rescheduled" ? `<label>New date</label><input id="d_date" type="date" value="${esc(String(v.preferred_date).slice(0, 10))}"><label>New time</label><input id="d_time" type="time" value="${esc(String(v.preferred_time || "10:00").slice(0, 5))}">` : "") +
    `<label>Note to the customer (optional)</label><textarea id="d_note" rows="3"></textarea><div class="dlg-actions"><button class="btn alt" onclick="dlg.close()">Cancel</button><button class="btn" onclick="sendDecision(${id},'${decision}')">Confirm &amp; email</button></div>`;
  dlg.showModal();
}

async function sendDecision(id, decision) {
  const body = { decision, note: $("#d_note").value, date: $("#d_date")?.value, time: $("#d_time")?.value };
  dlg.close();
  if (API_BASE) {
    try {
      const r = await call("POST", `/api/viewings/${id}/decision`, body);
      toast(r.email === "sent" ? "Saved. The customer has been emailed." : "Saved, but the email could not be sent.");
    } catch (e) { toast("Could not save the decision"); }
    return load();
  }
  const v = db.viewings.find((x) => x.id == id);
  Object.assign(v, { status: decision, admin_note: body.note }, body.date ? { preferred_date: body.date, preferred_time: body.time } : {});
  persist();
  render();
  toast("Demo mode: in live mode an email goes to " + v.email);
}

let pollTimer = null;
async function poll() {
  if (!API_BASE || !token || !db) return;
  const open = () => ["viewings", "submissions", "enquiries", "offers"].reduce((n, k) => n + db[k].filter(isNew).length, 0);
  try {
    const before = open();
    for (const k of ["viewings", "submissions", "enquiries", "offers"].filter(can)) db[k] = await call("GET", "/api/" + k);
    db.activity = await call("GET", "/api/activity");
    db.favorites = await call("GET", "/api/favorites");
    db.chat = can("chat") ? await call("GET", "/api/chat") : [];
    if (open() > before) toast("New request from the website");
    cur === "content" ? nav() : render();
  } catch (e) {}
}

function decideSub(id, decision) {
  const s = db.submissions.find((x) => x.id == id);
  dlg.innerHTML =
    `<h3>${decision === "approved" ? "Approve" : "Reject"} this property</h3><p class="lbl">${esc(s.property_title)} from ${esc(s.email)}<br>${decision === "approved" ? "It will be published on the website. " : ""}The uploader will be emailed automatically.</p>` +
    `<label>Note to the uploader (optional)</label><textarea id="d_note" rows="3"></textarea><div class="dlg-actions"><button class="btn alt" onclick="dlg.close()">Cancel</button><button class="btn" onclick="sendSubDecision(${id},'${decision}')">Confirm &amp; email</button></div>`;
  dlg.showModal();
}

async function sendSubDecision(id, decision) {
  const note = $("#d_note").value;
  dlg.close();
  if (API_BASE) {
    try {
      const r = await call("POST", `/api/submissions/${id}/decision`, { decision, note });
      toast(r.email === "sent" ? "Done. The uploader has been emailed." : "Saved, but the email could not be sent.");
    } catch (e) { toast("Could not save the decision"); }
    return load();
  }
  db.submissions.find((x) => x.id == id).status = decision;
  persist();
  render();
  toast("Demo mode: in live mode the uploader is emailed");
}

let chatTimer = null, chatId = null, chatLast = 0;
function showChat() {
  $("#chat").innerHTML = `<h2>Live chat</h2><p class="sub">Visitors chatting from the website. Every new chat is also emailed to the desk.</p><div class="chatbox"><div class="threads" id="threads"></div><div class="convo"><div class="msgs" id="msgs"><p class="lbl">Select a conversation.</p></div><div class="composer"><input id="reply" class="srch" placeholder="Type a reply…" onkeydown="if(event.key==='Enter')sendReply()"><button class="btn" onclick="sendReply()">Send</button></div></div></div>`;
  chatId = null;
  renderThreads();
}
function renderThreads() {
  const el = $("#threads");
  if (!el) return;
  if (!API_BASE) { el.innerHTML = `<p class="lbl pad">Connect the API (API_BASE) to use live chat.</p>`; return; }
  el.innerHTML = (db && db.chat || []).length
    ? db.chat.map((t) => `<div class="thread ${t.id == chatId ? "on" : ""}" onclick="openThread(${t.id})"><b>${esc(t.name)}</b>${Number(t.admin_unread) ? `<span class="bd">${t.admin_unread}</span>` : ""}<div class="lbl">${esc(t.property_title || "General")} · ${esc(String(t.last || "").slice(0, 40))}</div></div>`).join("")
    : `<p class="lbl pad">No chats yet.</p>`;
}
async function openThread(id) {
  chatId = id; chatLast = 0; $("#msgs").innerHTML = "";
  await chatTick();
}
async function chatTick() {
  if (!API_BASE || !token || !db || cur !== "chat") return;
  try {
    db.chat = await call("GET", "/api/chat");
    if (chatId) {
      const ms = await call("GET", `/api/chat/${chatId}/messages?after=${chatLast}`), box = $("#msgs");
      ms.forEach((m) => { chatLast = Math.max(chatLast, m.id); box.insertAdjacentHTML("beforeend", `<div class="msg ${m.sender}">${esc(m.body)}<small>${esc(String(m.created_at).slice(11, 16))}</small></div>`); });
      if (ms.length) box.scrollTop = box.scrollHeight;
    }
    renderThreads();
    nav();
  } catch (e) {}
}
async function sendReply() {
  const i = $("#reply"), v = i.value.trim();
  if (!chatId || !v) return;
  i.value = "";
  try { await call("POST", `/api/chat/${chatId}/reply`, { message: v }); } catch (e) { toast("Could not send"); }
  chatTick();
}

function forgot() {
  dlg.innerHTML = `<h3>Reset your password</h3><label>Admin email</label><input id="fe" type="email"><div class="dlg-actions"><button class="btn alt" onclick="dlg.close()">Cancel</button><button class="btn" onclick="sendForgot()">Email me a link</button></div>`;
  dlg.showModal();
}
async function sendForgot() {
  const email = $("#fe").value;
  dlg.close();
  if (!API_BASE) return toast("Demo mode: connect the API to reset passwords");
  try { await fetch(API_BASE + "/api/forgot", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ email }) }); } catch (e) {}
  toast("If that email has an account, a reset link is on its way.");
}
function resetDialog() {
  dlg.innerHTML = `<h3>Choose a new password</h3><label>New password (10+ characters)</label><input id="rp" type="password" autocomplete="new-password"><div class="dlg-actions"><button class="btn" onclick="doReset()">Save password</button></div>`;
  dlg.showModal();
}
async function doReset() {
  const r = await fetch(API_BASE + "/api/reset", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ token: new URLSearchParams(location.search).get("reset"), password: $("#rp").value }) });
  if (!r.ok) return toast((await r.json()).error || "Reset failed");
  dlg.close();
  history.replaceState(null, "", location.pathname);
  toast("Password updated. Sign in with it now.");
}
async function changePw() {
  try { await call("POST", "/api/account/password", { current: $("#cp").value, new: $("#np").value }); toast("Password updated"); $("#cp").value = ""; $("#np").value = ""; }
  catch (e) { toast("Could not update. Check your current password and use 10+ characters."); }
}

function decideOffer(id, decision) {
  const o = db.offers.find((x) => x.id == id), verb = { accepted: "Accept", declined: "Decline", countered: "Counter" }[decision];
  dlg.innerHTML =
    `<h3>${verb} this offer</h3><p class="lbl">${esc(o.name)} offered ${money(o.amount)} for ${esc(o.property_title || "a residence")}.<br>The buyer will be emailed automatically.</p>` +
    (decision === "countered" ? `<label>Counter-offer (USD)</label><input id="d_counter" type="number" min="0" value="${Number(o.amount)}">` : "") +
    `<label>Note to the buyer (optional)</label><textarea id="d_note" rows="3"></textarea><div class="dlg-actions"><button class="btn alt" onclick="dlg.close()">Cancel</button><button class="btn" onclick="sendOfferDecision(${id},'${decision}')">Confirm &amp; email</button></div>`;
  dlg.showModal();
}

async function sendOfferDecision(id, decision) {
  const body = { decision, note: $("#d_note").value, counter: $("#d_counter")?.value };
  dlg.close();
  if (API_BASE) {
    try {
      const r = await call("POST", `/api/offers/${id}/decision`, body);
      toast(r.email === "sent" ? "Done. The buyer has been emailed." : "Saved, but the email could not be sent.");
    } catch (e) { toast("Could not save the decision"); }
    return load();
  }
  const o = db.offers.find((x) => x.id == id);
  o.status = decision;
  if (decision === "countered") o.counter_amount = body.counter;
  persist();
  render();
  toast("Demo mode: in live mode the buyer is emailed");
}

let staff = [];
async function showStaff() {
  $("#staff").innerHTML = `<h2>Staff</h2><p class="sub">Invite colleagues and choose what each role can open.</p><div class="bar"><button class="btn" onclick="staffForm(null)">+ Invite staff</button></div><div class="wrap"><table id="stafft"></table></div><div class="note mt"><b>Roles.</b> super_admin: everything, including staff. manager: everything except staff. agent: residences, viewings, enquiries, offers and chat. reception: viewings, enquiries and chat. marketing: journal, agents, Quiet List and site content.</div>`;
  if (!API_BASE) { $("#stafft").innerHTML = `<tr><td class="lbl">Connect the API to manage staff.</td></tr>`; return; }
  try { staff = await call("GET", "/api/staff"); } catch (e) { return; }
  $("#stafft").innerHTML = "<tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr>" +
    staff.map((s) => `<tr><td>${esc(s.name || "")}</td><td>${esc(s.email)}</td><td>${esc(s.role)}</td><td><span class="tag ${Number(s.active) ? "g" : "r"}">${Number(s.active) ? "active" : "disabled"}</span></td><td><button class="btn alt" onclick="staffForm(${s.id})">Edit</button></td></tr>`).join("");
}
function staffForm(id) {
  const s = id ? staff.find((x) => x.id == id) : null;
  dlg.innerHTML = `<h3>${s ? "Edit" : "Invite"} staff member</h3><label>Name</label><input id="st_name" value="${esc(s ? s.name : "")}"><label>Email</label><input id="st_email" type="email" value="${esc(s ? s.email : "")}" ${s ? "disabled" : ""}><label>Role</label><select id="st_role">${["super_admin", "manager", "agent", "reception", "marketing"].map((r) => `<option ${r === (s ? s.role : "agent") ? "selected" : ""}>${r}</option>`).join("")}</select>${s ? `<label><input type="checkbox" id="st_active" ${Number(s.active) ? "checked" : ""}> Account active</label>` : ""}<div class="dlg-actions"><button class="btn alt" onclick="dlg.close()">Cancel</button><button class="btn" onclick="saveStaff(${id || 0})">${s ? "Save" : "Send invite"}</button></div>`;
  dlg.showModal();
}
async function saveStaff(id) {
  const body = { name: $("#st_name").value, email: $("#st_email").value, role: $("#st_role").value, active: id ? $("#st_active").checked : true };
  dlg.close();
  try {
    const r = id ? await call("PUT", "/api/staff/" + id, body) : await call("POST", "/api/staff", body);
    if (!id && r.email !== "sent") {
      dlg.innerHTML = `<h3>Invite link</h3><p class="lbl">The email could not be sent. Copy this link and send it to them. It works for 2 days.</p><input value="${esc(r.link)}" readonly onclick="this.select()"><div class="dlg-actions"><button class="btn" onclick="dlg.close()">Done</button></div>`;
      dlg.showModal();
    } else toast(id ? "Saved" : "Invite emailed");
  } catch (e) { toast("Could not save. Check the details."); }
  showStaff();
}

function route() {
  const h = location.hash.slice(1);
  cur =
    ["dashboard", "content", "deploy", "chat", "account", "staff"].includes(h) || M[h] ? h : "dashboard";
  if (!can(cur)) cur = "dashboard";
  qs = "";
  ["dashboard", "content", "deploy", "chat", "account", "staff"].forEach((x) =>
    $("#" + x).classList.toggle("on", x === cur),
  );
  $("#mod").classList.toggle("on", !!M[cur]);
  if (M[cur]) showMod();
  if (cur === "chat") showChat();
  if (cur === "staff") showStaff();
  if (db) render();
  else nav();
}

function start() {
  $("#login").style.display = "none";
  load();
  clearInterval(pollTimer);
  pollTimer = setInterval(poll, 10000); // live updates from the website
  clearInterval(chatTimer);
  chatTimer = setInterval(chatTick, 3000);
}

async function login(e) {
  e.preventDefault();
  const em = $("#em").value,
    pw = $("#pw").value,
    bad = (m = "Incorrect email or password.") => {
      $("#lerr").textContent = m;
      $("#lerr").classList.add("show");
    };
  if (API_BASE) {
    let code = 0;
    try {
      const r = await fetch(API_BASE + "/api/login", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email: em, password: pw }),
      });
      code = r.status;
      if (!r.ok) throw 0;
      setTok((await r.json()).token);
    } catch (x) {
      return bad(
        code === 401
          ? "Incorrect email or password."
          : code
            ? "The server replied with error " + code + ". Check the API window and api/config.php."
            : "Cannot reach the API at " + API_BASE + ". Is the API window (port 8000) open?",
      );
    }
  } else if (em !== "admin@meridianandstone.com" || pw !== "meridian20")
    return bad();
  else setTok("demo");
  start();
}

function logout() {
  setTok(null);
  clearInterval(pollTimer);
  clearInterval(chatTimer);
  db = null;
  $("#login").style.display = "grid";
  $("#pw").value = "";
}

if (API_BASE) $("#hint").style.display = "none";
if (new URLSearchParams(location.search).get("reset")) setTimeout(resetDialog, 0);
addEventListener("hashchange", route);
route();
if (token) start();