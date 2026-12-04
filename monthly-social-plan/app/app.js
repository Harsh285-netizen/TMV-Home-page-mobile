/* Monthly Social Plan — page logic.
 * Data lives in the artifact database (db capability) when the page runs on
 * claude.ai, and in localStorage otherwise. Paths:
 *   settings/app · clients/{clientId} · plans/{planId} · plans/{planId}/posts/{postId}
 */
(function () {
  "use strict";
  var R = window.SlideRenderer;
  var WP = window.MSPWP || null; // set when the page runs on the WordPress plugin
  function reviser() { return WP && S.readOnly ? agencyName() : "Claude"; }
  function agencyName() { return (WP && WP.config.agency) || S.settings.agencyName || "the agency"; }
  var root = document.getElementById("root");

  // ================================================================ utils
  function esc(v) {
    return String(v == null ? "" : v).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; });
  }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function uid(p) { return (p || "id") + "-" + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); }
  function slug(s) { return String(s || "").toLowerCase().replace(/&/g, "and").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "").slice(0, 40) || "post"; }
  function hash(str) { var h = 0; str = String(str); for (var i = 0; i < str.length; i++) { h = (h * 31 + str.charCodeAt(i)) | 0; } return (h >>> 0).toString(36); }
  function lsGet(k, d) { try { var v = localStorage.getItem(k); return v == null ? d : JSON.parse(v); } catch (e) { return d; } }
  function lsSet(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* storage unavailable */ } }
  function debounce(fn, ms) { var t; return function () { var a = arguments, self = this; clearTimeout(t); t = setTimeout(function () { fn.apply(self, a); }, ms); }; }
  function initials(name) { return String(name || "").split(/[\s&]+/).filter(Boolean).slice(0, 2).map(function (s) { return s[0]; }).join("").toUpperCase() || "?"; }
  function fmtInt(n) { return n == null || n === "" ? "—" : Number(n).toLocaleString("en-IN"); }
  function compact(n) { if (n == null || n === "") return "—"; n = Number(n); if (n >= 10000000) return (n / 10000000).toFixed(1).replace(/\.0$/, "") + "Cr"; if (n >= 100000) return (n / 100000).toFixed(1).replace(/\.0$/, "") + "L"; if (n >= 10000) return (n / 1000).toFixed(1).replace(/\.0$/, "") + "K"; return n.toLocaleString("en-IN"); }

  // ================================================================ dates
  var MONTHS = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
  var MON = MONTHS.map(function (m) { return m.slice(0, 3); });
  var DAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
  function pd(s) { var p = String(s).split("-").map(Number); return new Date(p[0], p[1] - 1, p[2] || 1); }
  function ds(d) { return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0"); }
  function today() { return ds(new Date()); }
  function fmtDay(s) { var d = pd(s); return DAYS[d.getDay()] + " " + MON[d.getMonth()] + " " + d.getDate(); }
  function fmtShort(s) { var d = pd(s); return MON[d.getMonth()] + " " + d.getDate(); }
  function monthLabel(m) { var p = m.split("-").map(Number); return MONTHS[p[1] - 1] + " " + p[0]; }
  function monthName(m) { return MONTHS[Number(m.split("-")[1]) - 1]; }
  function addMonths(m, n) { var d = pd(m + "-01"); d.setMonth(d.getMonth() + n); return ds(d).slice(0, 7); }
  function daysIn(m) { var d = pd(m + "-01"); return new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate(); }
  function weekStart(s) { var d = pd(s); d.setDate(d.getDate() - d.getDay()); return ds(d); }
  function fmtTime(t) { if (!t) return ""; var p = t.split(":").map(Number); var h = p[0] % 12 || 12; return h + ":" + String(p[1]).padStart(2, "0") + (p[0] < 12 ? " am" : " pm"); }
  function fmtStamp(iso) { if (!iso) return ""; var d = new Date(iso); if (isNaN(d)) return iso; return d.getDate() + " " + MON[d.getMonth()] + ", " + d.toLocaleTimeString("en-IN", { hour: "numeric", minute: "2-digit" }); }

  // ================================================================ labels
  var STATUS = { draft: "Draft", awaiting: "Awaiting approval", changes: "Changes requested", approved: "Approved", scheduled: "Scheduled", posted: "Posted" };
  var FORMAT = { carousel: "Carousel", single: "Single image", reel: "Reel", story: "Story" };
  var REEL_STATES = ["to film", "filmed", "editing", "ready"];
  var SCHEDULERS = { planoly: "Planoly", meta: "Meta Business Suite", buffer: "Buffer" };
  var FONT_CHOICES = ["DM Serif Display", "Fraunces", "Playfair Display", "Cormorant Garamond", "Libre Baskerville", "Lora", "Marcellus", "Yeseva One", "Abril Fatface", "Bebas Neue", "Anton", "Archivo Black", "Poppins", "Montserrat", "Work Sans", "Inter", "DM Sans", "Manrope", "Mukta", "Karla", "Nunito", "Rubik", "Space Grotesk", "Outfit"];
  var ICON = {
    plan: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="4" y="3" width="16" height="18" rx="3"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>',
    grid: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.3" cy="6.7" r="1" fill="currentColor"/></svg>',
    calendar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>',
    reels: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="5"/><path d="M3 8h18M8 3l3 5M14 3l3 5"/><path d="M10 12v5l4.5-2.5z" fill="currentColor"/></svg>',
    requests: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M4 13l2.5-8h11L20 13v6H4z"/><path d="M4 13h5l1 2h4l1-2h5"/></svg>',
    setup: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>',
    moon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>',
    sun: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>',
    left: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 6l-6 6 6 6"/></svg>',
    right: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 6l6 6-6 6"/></svg>',
    carousel: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 3h11a3 3 0 0 1 3 3v11h-2V6a1 1 0 0 0-1-1H7z"/><rect x="3" y="7" width="14" height="14" rx="3"/></svg>',
    reel: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>',
    tagged: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="10" r="3"/><path d="M6.5 19c1.2-2.6 3.2-4 5.5-4s4.3 1.4 5.5 4"/></svg>',
    gridtab: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18M15 3v18M3 9h18M3 15h18"/></svg>',
    reeltab: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="5"/><path d="M10 9v6l5-3z"/></svg>',
  };

  // ================================================================ state
  var S = {
    mode: "local", ready: false, readOnly: false, canAdmin: true, connectNote: "",
    settings: {}, clients: [], plans: [], posts: {},
    clientId: null, month: null, selectedId: null, route: "plan", igTab: "grid",
    editCaption: false, requestOpen: false, inboxFilter: "open", reelScope: "month",
    drafts: {}, user: { name: "", initials: "" }, theme: lsGet("msp:theme", null),
  };
  var caps = { db: null, downloads: null, assets: null, user: null };

  // ================================================================ store
  var Store = (function () {
    var queues = {};
    function queued(key, fn) {
      var prev = queues[key] || Promise.resolve();
      var next = prev.catch(function () {}).then(fn);
      queues[key] = next;
      return next;
    }
    var local = null, listeners = [];
    function persistLocal() { lsSet("msp:data:v1", local); listeners.forEach(function (l) { l(); }); }

    var api = {
      async init() {
        if (window.claude && typeof window.claude.use === "function") {
          try {
            var res = await Promise.all([
              window.claude.use("db"), window.claude.use("downloads"), window.claude.use("assets"), window.claude.use("user"),
            ]);
            caps.db = res[0]; caps.downloads = res[1]; caps.assets = res[2]; caps.user = res[3];
          } catch (e) { caps.db = null; }
        }
        if (caps.db) { S.mode = "db"; return; }
        S.mode = "local";
        local = lsGet("msp:data:v1", null);
        if (!local) {
          try {
            var seed = await (await fetch("seed.json")).json();
            local = fromBundle(seed);
          } catch (e) {
            local = { settings: { agencyName: "Finomes", userName: "" }, clients: [], plans: [], posts: {} };
          }
          lsSet("msp:data:v1", local);
        }
      },
      // ---- subscriptions: each returns an unsubscribe function
      watchSettings(cb) {
        if (S.mode === "local") { var f = function () { cb(clone(local.settings || {})); }; listeners.push(f); f(); return function () { listeners.splice(listeners.indexOf(f), 1); }; }
        return caps.db.doc("settings/app").onSnapshot(function (s) { cb(s.exists ? clone(s.data()) : {}); }, onDbError);
      },
      watchClients(cb) {
        if (S.mode === "local") { var f = function () { cb(clone(local.clients)); }; listeners.push(f); f(); return function () { listeners.splice(listeners.indexOf(f), 1); }; }
        return caps.db.collection("clients").onSnapshot(function (s) { gotFirst(s); cb(s.docs.map(function (d) { return clone(d.data()); })); }, onDbError);
      },
      watchPlans(clientId, cb) {
        if (S.mode === "local") { var f = function () { cb(clone(local.plans.filter(function (p) { return p.clientId === clientId; }))); }; listeners.push(f); f(); return function () { listeners.splice(listeners.indexOf(f), 1); }; }
        return caps.db.collection("plans").where("clientId", "==", clientId).onSnapshot(function (s) { cb(s.docs.map(function (d) { return clone(d.data()); })); }, onDbError);
      },
      watchPosts(planId, cb) {
        if (S.mode === "local") { var f = function () { cb(clone(local.posts[planId] || [])); }; listeners.push(f); f(); return function () { listeners.splice(listeners.indexOf(f), 1); }; }
        return caps.db.collection("plans/" + planId + "/posts").onSnapshot(function (s) { cb(s.docs.map(function (d) { return clone(d.data()); })); }, onDbError);
      },
      // ---- writes
      savePost(planId, post) {
        post = clone(post); post.planId = planId; post.updatedAt = new Date().toISOString();
        if (S.mode === "local") { var arr = local.posts[planId] = local.posts[planId] || []; var i = arr.findIndex(function (p) { return p.id === post.id; }); if (i >= 0) arr[i] = post; else arr.push(post); persistLocal(); return Promise.resolve(); }
        return queued("post/" + post.id, function () { return caps.db.doc("plans/" + planId + "/posts/" + post.id).set(post); });
      },
      deletePost(planId, id) {
        if (S.mode === "local") { local.posts[planId] = (local.posts[planId] || []).filter(function (p) { return p.id !== id; }); persistLocal(); return Promise.resolve(); }
        return queued("post/" + id, function () { return caps.db.doc("plans/" + planId + "/posts/" + id).delete(); });
      },
      savePlan(plan) {
        plan = clone(plan); delete plan.posts;
        if (S.mode === "local") { var i = local.plans.findIndex(function (p) { return p.id === plan.id; }); if (i >= 0) local.plans[i] = plan; else local.plans.push(plan); persistLocal(); return Promise.resolve(); }
        return queued("plan/" + plan.id, function () { return caps.db.doc("plans/" + plan.id).set(plan); });
      },
      async deletePlan(plan, posts) {
        if (S.mode === "local") { local.plans = local.plans.filter(function (p) { return p.id !== plan.id; }); delete local.posts[plan.id]; persistLocal(); return; }
        for (var i = 0; i < posts.length; i++) await caps.db.doc("plans/" + plan.id + "/posts/" + posts[i].id).delete();
        await caps.db.doc("plans/" + plan.id).delete();
      },
      saveClient(c) {
        c = clone(c);
        if (S.mode === "local") { var i = local.clients.findIndex(function (x) { return x.id === c.id; }); if (i >= 0) local.clients[i] = c; else local.clients.push(c); persistLocal(); return Promise.resolve(); }
        return queued("client/" + c.id, function () { return caps.db.doc("clients/" + c.id).set(c); });
      },
      deleteClient(id) {
        if (S.mode === "local") { local.clients = local.clients.filter(function (c) { return c.id !== id; }); persistLocal(); return Promise.resolve(); }
        return queued("client/" + id, function () { return caps.db.doc("clients/" + id).delete(); });
      },
      saveSettings(s) {
        s = clone(s);
        if (S.mode === "local") { local.settings = s; persistLocal(); return Promise.resolve(); }
        return queued("settings", function () { return caps.db.doc("settings/app").set(s); });
      },
      async importBundle(bundle, onProgress) {
        var data = fromBundle(bundle);
        if (S.mode === "local") { local = data; persistLocal(); return; }
        var writes = [["settings/app", data.settings]];
        data.clients.forEach(function (c) { writes.push(["clients/" + c.id, c]); });
        data.plans.forEach(function (p) {
          writes.push(["plans/" + p.id, p]);
          (data.posts[p.id] || []).forEach(function (post) { writes.push(["plans/" + p.id + "/posts/" + post.id, post]); });
        });
        for (var i = 0; i < writes.length; i++) {
          await caps.db.doc(writes[i][0]).set(writes[i][1]);
          if (onProgress) onProgress(i + 1, writes.length);
        }
      },
      async exportBundle() {
        var plans = [];
        if (S.mode === "local") {
          local.plans.forEach(function (p) { plans.push(Object.assign({}, p, { posts: (local.posts[p.id] || []).map(stripPlanId) })); });
          return { version: 1, settings: local.settings, clients: local.clients, plans: plans };
        }
        var cs = await caps.db.collection("clients").get();
        var ps = await caps.db.collection("plans").get();
        for (var i = 0; i < ps.docs.length; i++) {
          var p = clone(ps.docs[i].data());
          var posts = await caps.db.collection("plans/" + p.id + "/posts").get();
          p.posts = posts.docs.map(function (d) { return stripPlanId(clone(d.data())); });
          plans.push(p);
        }
        var st = await caps.db.doc("settings/app").get();
        return { version: 1, settings: st.exists ? clone(st.data()) : {}, clients: cs.docs.map(function (d) { return clone(d.data()); }), plans: plans };
      },
    };
    function stripPlanId(p) { var c = Object.assign({}, p); delete c.planId; return c; }
    function fromBundle(b) {
      var out = { settings: b.settings || {}, clients: b.clients || [], plans: [], posts: {} };
      (b.plans || []).forEach(function (p) {
        var id = p.id || (p.clientId + "--" + p.month);
        var meta = Object.assign({}, p, { id: id }); delete meta.posts;
        out.plans.push(meta);
        out.posts[id] = (p.posts || []).map(function (post) { return Object.assign({}, post, { planId: id }); });
      });
      return out;
    }
    return api;
  })();

  var firstTimer = null;
  function gotFirst(snap) {
    if (snap.metadata && !snap.metadata.fromCache && firstTimer) { clearTimeout(firstTimer); firstTimer = null; if (S.connectNote) { S.connectNote = ""; render(); } }
  }
  function onDbError(e) {
    console.warn("db error", e);
    if (firstTimer) { clearTimeout(firstTimer); firstTimer = null; }
    S.connectNote = e && e.code === "revoked" ? "Your access to this page changed. Reload to see the latest." : "Saved data can't be reached right now. Changes may not be saved.";
    render();
  }
  function writeFailed(e) {
    console.warn("write failed", e);
    var code = e && e.code;
    if (code === "invalid_argument") toast("You don't have permission to change this. Ask the agency for edit access.");
    else if (code === "quota_exceeded") toast("Storage is full. Delete old plans or clips, then try again.");
    else toast("That change wasn't saved. Check your connection and try again.");
  }

  // ================================================================ derived data
  function client() { return S.clients.find(function (c) { return c.id === S.clientId; }) || null; }
  function plan() { return S.plans.find(function (p) { return p.month === S.month; }) || null; }
  function sortPosts(a) { return a.slice().sort(function (x, y) { return (x.date + (x.time || "")).localeCompare(y.date + (y.time || "")) || String(x.id).localeCompare(y.id); }); }
  function posts() { var p = plan(); return p ? sortPosts(S.posts[p.id] || []) : []; }
  function allClientPosts() {
    var out = [];
    S.plans.forEach(function (p) { (S.posts[p.id] || []).forEach(function (x) { out.push(Object.assign({}, x, { planId: p.id, _month: p.month })); }); });
    return sortPosts(out);
  }
  function selected() { var ps = posts(); return ps.find(function (p) { return p.id === S.selectedId; }) || null; }
  function openRequests(list) { var n = 0; (list || allClientPosts()).forEach(function (p) { (p.changeRequests || []).forEach(function (r) { if (!r.resolved) n++; }); }); return n; }
  function isApproved(p) { return p.status === "approved" || p.status === "scheduled" || p.status === "posted"; }
  function brandHash(c) { return c ? hash(JSON.stringify([c.brandKit, c.handle, c.name, S.fontKey])) : "x"; }

  // ================================================================ fonts
  S.fontKey = "";
  var loadedFontLinks = {};
  async function ensureBrandFonts(c) {
    if (!c) return;
    var fams = [c.brandKit.fonts.heading, c.brandKit.fonts.body].filter(Boolean);
    fams.forEach(function (f) {
      if (loadedFontLinks[f] || f === "Inter" || f === "Fraunces") return;
      var l = document.createElement("link");
      l.rel = "stylesheet";
      l.href = "https://fonts.googleapis.com/css2?family=" + encodeURIComponent(f).replace(/%20/g, "+") + "&display=swap";
      document.head.appendChild(l);
      loadedFontLinks[f] = l;
    });
    var key = fams.join("|");
    try {
      await Promise.race([
        Promise.all(fams.map(function (f) { return document.fonts.load('48px "' + f + '"'); })),
        new Promise(function (r) { setTimeout(r, 3500); }),
      ]);
    } catch (e) { /* fall back to system fonts */ }
    if (S.fontKey !== key + ":ready") { S.fontKey = key + ":ready"; thumbCache = {}; refreshThumbs(); }
  }

  // ================================================================ images & thumbnails
  var imgCache = {};
  function imgSrc(v) { if (!v) return ""; return /^(data:|blob:|https:|\/)/.test(v) ? v : "/_blob/" + v; }
  function loadImage(v) {
    if (!v) return Promise.resolve(null);
    var src = imgSrc(v);
    if (!imgCache[src]) imgCache[src] = new Promise(function (res) {
      var im = new Image();
      im.onload = function () { res(im); };
      im.onerror = function () { res(null); };
      im.src = src;
    });
    return imgCache[src];
  }
  var BLANK = "data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==";
  var thumbCache = {}, thumbQueue = [], thumbBusy = false;
  function slideKey(post, i, w, c) {
    var s = (post.slides || [])[i] || {};
    return hash([post.id, i, w, s.text, s.layout, s.image, post.pillar, post.format, (post.slides || []).length, brandHash(c)].join("¦"));
  }
  function thumb(post, i, w, c) {
    c = c || client();
    if (!post.slides || !post.slides.length) post = Object.assign({}, post, { slides: [{ order: 1, text: post.title, layout: R.defaultLayout(post, 0, 1) }] });
    var key = slideKey(post, i, w, c);
    if (thumbCache[key]) return { key: key, src: thumbCache[key] };
    if (!thumbQueue.some(function (q) { return q.key === key; })) thumbQueue.push({ key: key, post: post, i: i, w: w, c: c });
    pumpThumbs();
    return { key: key, src: BLANK };
  }
  function thumbImg(post, i, w, cls, alt) {
    var t = thumb(post, i || 0, w || 240);
    return '<img class="' + (cls || "") + '" data-thumb="' + t.key + '" src="' + t.src + '" alt="' + esc(alt == null ? post.title : alt) + '" loading="lazy" decoding="async" draggable="false">';
  }
  function pumpThumbs() {
    if (thumbBusy || !thumbQueue.length) return;
    thumbBusy = true;
    var job = thumbQueue.shift();
    renderSlideCanvas(job.post, job.i, job.w, job.c).then(function (cv) {
      try { thumbCache[job.key] = cv.toDataURL("image/jpeg", 0.86); } catch (e) { thumbCache[job.key] = BLANK; }
      document.querySelectorAll('img[data-thumb="' + job.key + '"]').forEach(function (im) { im.src = thumbCache[job.key]; });
    }).catch(function (e) { console.warn(e); }).then(function () {
      thumbBusy = false;
      setTimeout(pumpThumbs, 0);
    });
  }
  function refreshThumbs() { document.querySelectorAll("img[data-thumb]").forEach(function () {}); render(); }
  async function renderSlideCanvas(post, i, width, c) {
    var slides = post.slides && post.slides.length ? post.slides : [{ order: 1, text: post.title }];
    var slide = slides[i] || slides[0];
    var size = R.sizeFor(post, slide);
    var cv = document.createElement("canvas");
    cv.width = width;
    cv.height = Math.round(width * size[1] / size[0]);
    var res = await Promise.all([loadImage(slide.image), loadImage(c && c.brandKit && c.brandKit.logo)]);
    R.draw(cv.getContext("2d"), { post: post, slide: slide, index: i, total: slides.length, client: c, image: res[0], logo: res[1] });
    return cv;
  }
  function canvasBlob(cv) { return new Promise(function (res) { cv.toBlob(function (b) { res(b); }, "image/png"); }); }
  async function slidePng(post, i, c) {
    var slide = post.slides[i];
    var size = R.sizeFor(post, slide);
    var cv = await renderSlideCanvas(post, i, size[0], c);
    return canvasBlob(cv);
  }

  // ================================================================ toasts & dialogs
  function toast(msg) {
    var el = document.createElement("div");
    el.className = "toast";
    el.textContent = msg;
    document.getElementById("toasts").appendChild(el);
    setTimeout(function () { el.remove(); }, 3800);
  }
  var modalEl = null, modalOnClose = null;
  function openModal(html, opts) {
    closeModal();
    modalEl = document.createElement("div");
    modalEl.className = "overlay";
    modalEl.setAttribute("role", "dialog");
    modalEl.setAttribute("aria-modal", "true");
    modalEl.innerHTML = html;
    document.body.appendChild(modalEl);
    modalOnClose = opts && opts.onClose;
    modalEl.addEventListener("click", function (e) { if (e.target === modalEl) closeModal(); });
    var f = modalEl.querySelector("[autofocus], input, textarea, select, button");
    if (f) setTimeout(function () { f.focus(); }, 20);
    return modalEl;
  }
  function closeModal() {
    if (!modalEl) return;
    modalEl.remove();
    modalEl = null;
    var cb = modalOnClose; modalOnClose = null;
    if (cb) cb();
  }
  function confirmBox(title, body, okLabel, danger) {
    return new Promise(function (resolve) {
      var done = false;
      var m = openModal('<div class="modal"><h2>' + esc(title) + '</h2><p class="muted" style="margin:0">' + esc(body) + '</p><div class="foot"><button class="btn" data-x="no">Cancel</button><button class="btn ' + (danger ? "primary" : "primary") + '" data-x="yes" style="' + (danger ? "background:var(--danger);border-color:var(--danger);color:#fff" : "") + '">' + esc(okLabel || "OK") + "</button></div></div>", { onClose: function () { if (!done) resolve(false); } });
      m.addEventListener("click", function (e) {
        var b = e.target.closest("[data-x]");
        if (!b) return;
        done = true;
        closeModal();
        resolve(b.dataset.x === "yes");
      });
    });
  }
  async function copyText(text, label) {
    try { await navigator.clipboard.writeText(text); toast((label || "Text") + " copied"); }
    catch (e) {
      openModal('<div class="modal"><h2>Copy ' + esc((label || "text").toLowerCase()) + '</h2><p class="muted" style="margin:0">Your browser blocked automatic copying. Select the text below and copy it.</p><textarea id="copy-fallback" rows="8" readonly>' + esc(text) + '</textarea><div class="foot"><button class="btn primary" data-act="closeModal">Done</button></div></div>');
      var ta = document.getElementById("copy-fallback"); if (ta) { ta.focus(); ta.select(); }
    }
  }
  async function saveFile(filename, blob) {
    if (caps.downloads) {
      try { await caps.downloads.save({ filename: filename, data: blob }); toast("Saved " + filename); return true; }
      catch (e) {
        var code = e && e.code;
        if (code === "declined") toast("Download cancelled");
        else if (code === "rate_limited") toast("Another download is waiting for your OK. Try again in a moment.");
        else if (code === "host_unavailable") toast("This app can't save files. Open the page in a browser to download.");
        else toast("Couldn't download " + filename + ".");
        return false;
      }
    }
    if (window.claude && !WP) { toast("Downloads aren't available in this view."); return false; }
    var a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);
    toast("Saved " + filename);
    return true;
  }

  // ================================================================ mutations
  function findPost(id) {
    var all = allClientPosts();
    return all.find(function (p) { return p.id === id; }) || null;
  }
  function commitPost(post, msg) {
    var planId = post.planId || (plan() && plan().id);
    var clean = Object.assign({}, post); delete clean._month;
    // optimistic local update
    var arr = S.posts[planId] = S.posts[planId] || [];
    var i = arr.findIndex(function (p) { return p.id === clean.id; });
    if (i >= 0) arr[i] = clean; else arr.push(clean);
    render();
    return Store.savePost(planId, clean).then(function () { if (msg) toast(msg); }, writeFailed);
  }
  function movePost(post, newDate, msg) {
    if (!newDate || newDate === post.date) return;
    var p = clone(post);
    if (p.movedFrom && p.movedFrom === newDate) p.movedFrom = null;
    else if (!p.movedFrom) p.movedFrom = p.date;
    p.date = newDate;
    return commitPost(p, msg === false ? null : "Moved to " + fmtDay(newDate));
  }
  function setStatus(post, status, msg) {
    var p = clone(post);
    p.status = status;
    return commitPost(p, msg);
  }

  // ================================================================ rendering
  var renderQueued = false;
  function render() {
    if (renderQueued) return;
    renderQueued = true;
    requestAnimationFrame(function () { renderQueued = false; renderNow(); });
  }
  function renderNow() {
    // keep focus, caret and inner scroll positions across re-renders
    var active = document.activeElement, focusId = active && active.id && root.contains(active) ? active.id : null, selStart = null, selEnd = null;
    try { if (focusId && "selectionStart" in active) { selStart = active.selectionStart; selEnd = active.selectionEnd; } } catch (e) { /* not a text control */ }
    var scrolls = {};
    root.querySelectorAll("[data-keep-scroll]").forEach(function (el) { scrolls[el.dataset.keepScroll] = [el.scrollTop, el.scrollLeft]; });

    document.documentElement.classList.toggle("readonly", S.readOnly);
    root.className = S.readOnly ? "readonly" : "";
    root.innerHTML = S.ready ? appHtml() : loadingHtml();

    root.querySelectorAll("[data-keep-scroll]").forEach(function (el) { var s = scrolls[el.dataset.keepScroll]; if (s) { el.scrollTop = s[0]; el.scrollLeft = s[1]; } });
    if (focusId) { var el = document.getElementById(focusId); if (el) { el.focus({ preventScroll: true }); try { if (selStart != null) el.setSelectionRange(selStart, selEnd); } catch (e) { /* ignore */ } } }
  }
  function loadingHtml() {
    return '<div class="loading"><div><h2 style="font-family:var(--serif)">Monthly Social Plan</h2><p>' + esc(S.connectNote || "Loading your plans…") + "</p></div></div>";
  }

  function appHtml() {
    var c = client();
    var body;
    if (!S.clients.length) body = noClientsHtml();
    else if (!c) body = '<div class="loading"><p>Choose a client.</p></div>';
    else if (S.route === "reels") body = reelsPage();
    else if (S.route === "requests") body = requestsPage();
    else if (S.route === "setup") body = setupPage();
    else if (S.route === "grid") body = gridPage();
    else if (S.route === "calendar") body = calendarPage();
    else body = planPage();
    var note = S.connectNote ? '<div class="banner warn" role="status" style="margin-bottom:16px">' + esc(S.connectNote) + "</div>" : "";
    var local = S.mode === "local" && !S.readOnly ? '<div class="banner" style="margin-bottom:16px"><b>Local mode.</b> Changes are saved in this browser only. Open the published page on claude.ai to share plans with your team and clients.</div>' : "";
    var cv = S.readOnly ? '<div class="banner" style="margin-bottom:16px"><b>Client view.</b> Approve each post, or tell us what to change. ' + (S.canAdmin ? '<button class="link-btn" data-act="exitClientView">Exit client view</button>' : "") + "</div>" : "";
    return '<div class="app">' + railHtml(c) + '<main class="main" id="main">' + note + cv + local + body + "</main></div>";
  }

  function logoHtml(c, size) {
    if (!c) return '<span class="mono" style="background:#E9B44C;color:#2C1252;font-weight:700">?</span>';
    if (c.brandKit.logo) return '<img src="' + esc(imgSrc(c.brandKit.logo)) + '" alt="' + esc(c.name) + ' logo">';
    var col = c.brandKit.colors;
    return '<span class="mono" style="background:' + esc(col.primary) + ";color:" + esc(R.readableOn(col.primary, col.background)) + ";font-family:'" + esc(c.brandKit.fonts.heading) + "',var(--serif);font-size:" + (size || 18) + 'px">' + esc(initials(c.name)) + "</span>";
  }

  function railHtml(c) {
    var nOpen = openRequests();
    var toReview = posts().filter(function (p) { return p.status === "awaiting"; }).length;
    function btn(route, label, badge, agencyOnly) {
      return '<a class="rail-btn" href="#' + route + '" ' + (agencyOnly ? "data-agency " : "") + (S.route === route ? 'aria-current="page"' : "") + ' aria-label="' + label + '">' + ICON[route] + (badge ? '<span class="badge">' + badge + "</span>" : "") + '<span class="tip">' + label + "</span></a>";
    }
    var dark = isDark();
    return '<aside class="rail" aria-label="Navigation">' +
      '<button class="client-btn" data-act="clientMenu" aria-label="Switch client: ' + esc(c ? c.name : "none") + '" ' + (canSwitch() ? "" : "disabled") + ">" + logoHtml(c) + (canSwitch() ? '<span class="chev">⇅</span>' : "") + "</button>" +
      "<nav>" + btn("plan", "Plan", toReview || "", false) + btn("grid", "Instagram grid", "", false) + btn("calendar", "Calendar", "", false) + btn("reels", "Reel Studio", "", true) + btn("requests", "Requests inbox", nOpen || "", true) + "</nav>" +
      '<div class="spacer"></div>' +
      btn("setup", "Settings", "", true) +
      '<button class="rail-btn" data-act="toggleTheme" aria-label="Switch to ' + (dark ? "light" : "dark") + ' mode">' + (dark ? ICON.sun : ICON.moon) + '<span class="tip">' + (dark ? "Light" : "Dark") + " mode</span></button>" +
      (WP ? '<button class="avatar" data-act="accountMenu" aria-label="Account: ' + esc(S.user.name || "you") + '" title="' + esc(S.user.name || "Account") + '">' + esc(S.user.initials || "?") + "</button>" : '<div class="avatar" title="' + esc(S.user.name || S.settings.userName || "You") + '">' + esc(S.user.initials || initials(S.settings.userName || S.settings.agencyName || "F")) + "</div>") +
      "</aside>";
  }

  function noClientsHtml() {
    return '<div class="card empty"><h3>No clients yet</h3><p>Add your first client in Settings, or ask Claude to run <code class="cmd">/setup-client</code>. You can also load the sample client to see every feature working.</p><div class="row" style="justify-content:center"><button class="btn primary" data-act="loadDemo" data-agency>Load sample client</button><a class="btn" href="#setup" data-agency>Add a client</a></div></div>';
  }

  function monthOptions(sel) {
    var months = S.plans.map(function (p) { return p.month; }).sort().reverse();
    var opts = months.map(function (m) { return '<option value="' + m + '"' + (m === sel ? " selected" : "") + ">" + monthLabel(m) + "</option>"; }).join("");
    if (!S.readOnly) {
      var next = months.length ? addMonths(months[0], 1) : today().slice(0, 7);
      opts += '<option value="__new">+ Start ' + monthLabel(next) + "</option>";
    }
    return opts;
  }

  // ---------------------------------------------------------------- plan page
  function planPage() {
    var c = client(), p = plan(), ps = posts();
    if (!p) {
      return heroHtml(c, p, ps) + '<div class="card empty"><h3>No plan for this month yet</h3><p>Pick a month above, or start a new one.</p></div>';
    }
    return '<div class="layout"><div class="col">' + heroHtml(c, p, ps) + (ps.length ? scheduleHtml(c, p, ps) + postsSectionHtml(c, p, ps) : emptyPlanHtml(c, p)) + '</div><aside class="side" aria-label="Plan tools">' + sidebarHtml(c, p, ps) + "</aside></div>";
  }
  function emptyPlanHtml(c, p) {
    return '<section class="card empty" id="schedule"><h3>' + esc(monthLabel(p.month)) + " is empty</h3><p>Ask Claude to plan it: <code class=\"cmd\">/plan-month " + esc(monthLabel(p.month)) + "</code>. Claude studies " + esc(c.handle) + "'s feed and brand kit and writes every post. Or add posts by hand.</p>" +
      (c.recentPosts && c.recentPosts.length ? "" : '<p class="muted">No feed data yet. Run <code class="cmd">/analyze-feed</code> first so the plan is based on what works.</p>') +
      '<div class="row" style="justify-content:center"><button class="btn primary" data-act="addPost" data-agency>+ Add a post</button><button class="btn" data-act="copyCmd" data-cmd="/plan-month ' + esc(monthLabel(p.month)) + '" data-agency>Copy command for Claude</button></div></section>';
  }

  function heroHtml(c, p, ps) {
    var reels = ps.filter(function (x) { return x.format === "reel"; }).length;
    var approved = ps.filter(isApproved).length;
    var review = ps.filter(function (x) { return x.status === "awaiting"; }).length;
    var changes = ps.filter(function (x) { return x.status === "changes"; }).length;
    var month = p ? p.month : S.month;
    var total = ps.length || 1;
    return '<section class="card hero" aria-labelledby="plan-title"><div style="min-width:0">' +
      '<div class="label">' + esc(c.name) + " · " + ps.length + " posts · " + reels + " reels · " + approved + " approved</div>" +
      '<h1 id="plan-title"><em>' + esc(month ? monthName(month) : "") + "</em> Social Plan</h1>" +
      '<div class="steps">' +
      '<div class="step"><b>01</b><p>' + (WP && S.readOnly ? esc(agencyName()) : "Claude") + ' plans and designs next month from what works on your feed.</p></div>' +
      '<div class="step"><b>02</b><p>You approve each post, or say what to change.</p></div>' +
      '<div class="step"><b>03</b><p>Approved posts go to ' + esc(SCHEDULERS[c.scheduler] || "the scheduler") + " with auto-post off. Reels get edited in Reel Studio.</p></div>" +
      "</div>" + (p && p.summary ? '<p class="muted" style="margin:16px 0 0;max-width:72ch">' + esc(p.summary) + "</p>" : "") + "</div>" +
      '<div class="stats" aria-label="This month">' +
      '<label class="sr" for="month-top">Month</label><select id="month-top" data-change="month">' + monthOptions(month) + "</select>" +
      '<div class="nums num"><div><b>' + ps.length + "</b><span>Posts</span></div><div><b>" + approved + "</b><span>Approved</span></div><div><b>" + review + "</b><span>To review</span></div></div>" +
      '<div class="meter" aria-hidden="true"><i style="width:' + (approved / total * 100) + '%;background:#7BE0A4"></i><i style="width:' + (changes / total * 100) + '%;background:#F2B54C"></i></div>' +
      '<div style="font-size:12px;opacity:.85">' + (changes ? changes + " with requested changes · " : "") + (ps.length ? Math.round(approved / total * 100) + "% approved" : "No posts yet") + "</div>" +
      '<div class="row" data-agency><button class="btn sm" data-act="exportApproved" style="background:#fff;color:#3B1A6B;border-color:#fff">Export approved</button><button class="btn sm ghost" data-act="copyClientLink" style="color:inherit">Client view link</button></div>' +
      "</div></section>";
  }

  // ---------------------------------------------------------------- schedule
  function calendarHtml(p, ps, big) {
    var m = p.month, first = pd(m + "-01"), n = daysIn(m), lead = first.getDay();
    var keyDates = {};
    (p.keyDates || []).forEach(function (k) { keyDates[k.date] = k.name; });
    var byDate = {};
    ps.forEach(function (x) { (byDate[x.date] = byDate[x.date] || []).push(x); });
    var cells = "";
    for (var i = 0; i < lead; i++) cells += '<div class="day out" aria-hidden="true"></div>';
    var t = today();
    for (var d = 1; d <= n; d++) {
      var date = m + "-" + String(d).padStart(2, "0");
      var items = (byDate[date] || []).map(function (x) {
        return '<button class="chip' + (x.id === S.selectedId ? " sel" : "") + '" data-act="select" data-id="' + x.id + '" data-drag="post" data-post="' + x.id + '" title="' + esc(x.title + " · " + FORMAT[x.format] + " · " + STATUS[x.status]) + '">' + thumbImg(x, 0, 120, "", "") + '<span class="dot ' + x.status + '"></span><span class="t">' + esc(x.title) + "</span></button>";
      }).join("");
      cells += '<div class="day' + (date === t ? " today" : "") + '" data-drop="day" data-date="' + date + '" aria-label="' + fmtDay(date) + '"><div class="d"><span class="num">' + d + "</span>" + (keyDates[date] ? '<span class="key" title="' + esc(keyDates[date]) + '">' + esc(keyDates[date]) + "</span>" : "") + "</div>" + items + "</div>";
    }
    var trail = (7 - ((lead + n) % 7)) % 7;
    for (var j = 0; j < trail; j++) cells += '<div class="day out" aria-hidden="true"></div>';
    return '<div class="cal' + (big ? " big" : "") + '"><div class="cal-head">' + DAYS.map(function (x) { return '<span class="label">' + x + "</span>"; }).join("") + '</div><div class="cal-grid">' + cells + "</div>" +
      '<div class="legend"><span><i class="dot approved"></i>Approved</span><span><i class="dot awaiting"></i>Awaiting</span><span><i class="dot changes"></i>Changes requested</span><span><i class="dot draft"></i>Draft</span>' + (S.readOnly ? "" : "<span>Drag a post to another day to move it.</span>") + "</div></div>";
  }

  function scheduleHtml(c, p, ps) {
    return '<section class="card" id="schedule" aria-labelledby="sched-title"><div class="section-head"><div><div class="label">Schedule</div><h2 id="sched-title">' + esc(monthLabel(p.month)) + '</h2></div><button class="btn primary" data-act="addPost" data-agency>+ Add a post</button></div>' +
      '<div class="sched">' + calendarHtml(p, ps) + '<div><div class="label" style="margin-bottom:8px;text-align:center">Your Instagram grid</div>' + phoneHtml(c, p, ps) + "</div></div></section>";
  }

  function feedItems(c, p, ps) {
    // planned posts for this month (newest first) + earlier plan months + recent real posts
    var planned = ps.filter(function (x) { return x.format !== "story"; }).slice().reverse().map(function (x) { return { kind: "plan", post: x }; });
    var earlier = [];
    S.plans.filter(function (pl) { return pl.month < p.month; }).sort(function (a, b) { return b.month.localeCompare(a.month); }).forEach(function (pl) {
      sortPosts(S.posts[pl.id] || []).reverse().forEach(function (x) { if (x.format !== "story") earlier.push({ kind: x.status === "posted" ? "real" : "plan", post: x, other: true }); });
    });
    var real = (c.recentPosts || []).slice().sort(function (a, b) { return b.date.localeCompare(a.date); }).map(function (r) {
      return { kind: "real", post: { id: "rp-" + r.id, date: r.date, format: r.format, pillar: "", title: r.title, slides: r.image ? [{ order: 1, text: r.title, image: r.image }] : [{ order: 1, text: r.title + (r.hook && r.hook !== r.title ? "\n" + r.hook : ""), layout: r.format === "reel" ? "reelcover" : r.format === "carousel" ? "cover" : "single" }] }, recent: r };
    });
    return planned.concat(earlier, real);
  }

  function phoneHtml(c, p, ps) {
    var items = feedItems(c, p, ps);
    if (S.igTab === "reels") items = items.filter(function (i) { return i.post.format === "reel"; });
    var tiles;
    if (S.igTab === "tagged") tiles = '<div class="ig-empty">Posts that tag ' + esc(c.handle) + " show here on Instagram. They aren't part of the plan.</div>";
    else if (!items.length) tiles = '<div class="ig-empty">Nothing to show yet.</div>';
    else tiles = items.map(function (it) {
      var x = it.post;
      var drag = it.kind === "plan" && !it.other && !S.readOnly;
      var fmt = x.format === "carousel" ? ICON.carousel : x.format === "reel" ? ICON.reel : "";
      return '<button class="tile' + (it.kind === "real" ? " real" : "") + (x.id === S.selectedId ? " sel" : "") + '" ' + (it.kind === "plan" && !it.other ? 'data-act="select" data-id="' + x.id + '"' : it.other ? 'data-act="openMonth" data-month="' + esc(x.planId ? (S.plans.find(function (q) { return q.id === x.planId; }) || {}).month : "") + '" data-id="' + x.id + '"' : 'data-act="realInfo" data-id="' + esc(x.id) + '"') +
        (drag ? ' data-drag="tile" data-post="' + x.id + '" data-drop="tile" data-target="' + x.id + '"' : "") +
        ' title="' + esc(x.title + " · " + fmtDay(x.date)) + '">' + thumbImg(x, 0, 200, "", "") +
        '<span class="lbl">' + (it.kind === "plan" ? '<i class="dot ' + x.status + '"></i>' : "") + esc(fmtShort(x.date)) + "</span>" + (fmt ? '<span class="fmt">' + fmt + "</span>" : "") + "</button>";
    }).join("");
    var postsCount = c.postsCount != null ? c.postsCount : null;
    return '<div class="phone"><div class="ig-top"><div class="ig-handle"><span>' + esc((c.handle || "").replace(/^@/, "")) + '</span><span aria-hidden="true">☰</span></div>' +
      '<div class="ig-prof"><div class="ig-av">' + logoHtml(c, 24) + '</div><div class="ig-counts num"><div><b>' + compact(postsCount) + "</b><span>posts</span></div><div><b>" + compact(c.followers) + "</b><span>followers</span></div><div><b>" + compact(c.following) + "</b><span>following</span></div></div></div>" +
      '<div class="ig-bio"><b>' + esc(c.name) + '</b><br><span class="cat">' + esc(c.category || "") + "</span><br>" + esc(c.bio || "") + (c.link ? '<br><a href="https://' + esc(c.link.replace(/^https?:\/\//, "")) + '" target="_blank" rel="noopener">' + esc(c.link.replace(/^https?:\/\//, "")) + "</a>" : "") + "</div></div>" +
      '<div class="ig-tabs" role="tablist">' + ["grid", "reels", "tagged"].map(function (t) { return '<button role="tab" aria-selected="' + (S.igTab === t) + '" data-act="igTab" data-tab="' + t + '" aria-label="' + t + '">' + ICON[t === "grid" ? "gridtab" : t === "reels" ? "reeltab" : "tagged"] + "</button>"; }).join("") + "</div>" +
      '<div class="ig-grid" data-keep-scroll="ig">' + tiles + "</div></div>" +
      (S.readOnly ? "" : '<p class="muted" style="font-size:12px;text-align:center;margin:8px 0 0">Drag a planned tile onto another to swap their days.' + (c.demo ? " Profile numbers are demo data." : "") + "</p>");
  }

  // ---------------------------------------------------------------- posts
  function postsSectionHtml(c, p, ps) {
    if (!S.selectedId || !ps.some(function (x) { return x.id === S.selectedId; })) S.selectedId = (ps.find(function (x) { return x.status === "awaiting" || x.status === "changes"; }) || ps[0]).id;
    var weeks = {};
    ps.forEach(function (x) { var w = weekStart(x.date); (weeks[w] = weeks[w] || []).push(x); });
    var list = Object.keys(weeks).sort().map(function (w) {
      return '<div class="week"><h4 class="label">Week of ' + fmtShort(w) + "</h4>" + weeks[w].map(function (x) {
        return '<button class="prow" data-act="select" data-id="' + x.id + '" aria-current="' + (x.id === S.selectedId) + '">' + thumbImg(x, 0, 100, "", "") + '<span style="min-width:0"><span class="t">' + esc(x.title) + '</span><span class="m">' + fmtDay(x.date) + " · " + FORMAT[x.format] + '</span></span><span class="dot ' + x.status + '" title="' + STATUS[x.status] + '"></span></button>';
      }).join("") + "</div>";
    }).join("");
    return '<section class="card" id="posts" aria-labelledby="posts-title"><div class="section-head"><div><div class="label">Post by post</div><h2 id="posts-title">Review each post</h2></div><div class="row"><span class="muted" style="font-size:13px">' + ps.filter(isApproved).length + " of " + ps.length + ' approved</span></div></div><div class="pbp"><div class="plist" data-keep-scroll="plist">' + list + '</div><div class="detail" id="detail">' + detailHtml(c, p, ps) + "</div></div></section>";
  }

  function formatLine(x) {
    var n = (x.slides || []).length;
    if (x.format === "reel") {
      var secs = (x.shotList || []).reduce(function (a, s) { return a + Number(s.seconds || 0); }, 0);
      return "<b>Reel, " + (x.shotList || []).length + " clips · " + secs + " s</b> / " + (x.shotList && x.shotList.length ? "Shot list ready" : "Shot list needed") + (x.reelStatus ? " · " + esc(x.reelStatus) : "");
    }
    var ready = n && x.slides.every(function (s) { return s.text && s.text.trim(); });
    if (x.format === "carousel") return "<b>Carousel, " + n + " slide" + (n === 1 ? "" : "s") + "</b> / " + (ready ? "Design ready" : "Design in progress");
    return "<b>" + FORMAT[x.format] + "</b> / " + (ready ? "Design ready" : "Design in progress");
  }

  function detailHtml(c, p, ps) {
    var x = selected();
    if (!x) return '<div class="empty"><p>Select a post.</p></div>';
    var idx = ps.indexOf(x);
    var tall = x.format === "reel" || x.format === "story";
    var slides = x.slides || [];
    var dayOpts = "";
    for (var d = 1; d <= daysIn(p.month); d++) { var dd = p.month + "-" + String(d).padStart(2, "0"); dayOpts += '<option value="' + dd + '"' + (dd === x.date ? " selected" : "") + ">" + fmtDay(dd) + "</option>"; }

    var strip = slides.map(function (s, i) {
      return '<div class="slide' + (tall ? " tall" : "") + '" data-drag="slide" data-index="' + i + '" data-drop="slide" data-target="' + i + '"><button class="open" data-act="lightbox" data-index="' + i + '" aria-label="Enlarge slide ' + (i + 1) + '">' + thumbImg(x, i, 260, "", "Slide " + (i + 1)) + '</button><span class="n">' + (i + 1) + "</span>" + (slides.length > 1 && !S.readOnly ? '<button class="x" data-act="removeSlide" data-index="' + i + '" aria-label="Remove slide ' + (i + 1) + '">×</button>' : "") + "</div>";
    }).join("") + (!S.readOnly && (x.format === "carousel") && slides.length < 10 ? '<button class="slide add" data-act="addSlide" style="width:128px">+ Slide</button>' : "");

    var shots = "";
    if (x.format === "reel") {
      var rows = (x.shotList || []).map(function (s, i) {
        if (S.readOnly) return "<tr><td class=\"clip\">" + s.clip + '</td><td class="num">' + esc(s.seconds) + " s</td><td>" + esc(s.shot) + (s.broll ? '<br><small class="muted">B-roll: ' + esc(s.broll) + "</small>" : "") + "</td><td>" + esc(s.onScreenText || "") + "</td></tr>";
        return '<tr><td class="clip">' + s.clip + '</td><td class="sec"><input type="number" min="1" max="60" step="0.5" id="shot-' + i + '-seconds" data-shot="' + i + '" data-field="seconds" value="' + esc(s.seconds) + '" aria-label="Seconds for clip ' + s.clip + '"></td><td><textarea rows="2" id="shot-' + i + '-shot" data-shot="' + i + '" data-field="shot" aria-label="Shot for clip ' + s.clip + '">' + esc(s.shot) + '</textarea><input type="text" id="shot-' + i + '-broll" data-shot="' + i + '" data-field="broll" value="' + esc(s.broll || "") + '" placeholder="B-roll (optional)" style="margin-top:4px" aria-label="B-roll for clip ' + s.clip + '"></td><td><textarea rows="2" id="shot-' + i + '-text" data-shot="' + i + '" data-field="onScreenText" aria-label="On-screen text for clip ' + s.clip + '">' + esc(s.onScreenText || "") + '</textarea></td><td><button class="icon-btn" data-act="removeShot" data-index="' + i + '" aria-label="Remove clip ' + s.clip + '">×</button></td></tr>';
      }).join("");
      shots = '<div class="sub"><div class="label"><span>Shot list</span>' + (S.readOnly ? "" : '<button class="btn sm" data-act="addShot">+ Clip</button>') + '</div><div class="table-wrap"><table class="shots"><thead><tr><th>Clip</th><th>Sec</th><th>Shot</th><th>On-screen text</th>' + (S.readOnly ? "" : "<th></th>") + "</tr></thead><tbody>" + rows + "</tbody></table></div>" +
        '<div class="field"><span>Audio suggestion</span>' + (S.readOnly ? "<div>" + esc(x.audio || "—") + "</div>" : '<input type="text" id="audio-input" data-postfield="audio" value="' + esc(x.audio || "") + '">') + "</div>" +
        '<a class="btn" href="#reels" data-act="toReelStudio" data-id="' + x.id + '" data-agency style="align-self:start">Open reel in Reel Studio →</a></div>';
    }

    var cap;
    if (S.editCaption && !S.readOnly) {
      cap = '<div class="field"><span>Caption</span><textarea id="cap-edit" rows="9">' + esc(draft("cap", x.caption || "")) + '</textarea></div><div class="field"><span>Hashtags (3–5, separated by spaces)</span><input type="text" id="tags-edit" value="' + esc(draft("tags", (x.hashtags || []).join(" "))) + '"></div><div class="field"><span>First comment</span><textarea id="fc-edit" rows="2">' + esc(draft("fc", x.firstComment || "")) + '</textarea></div><div class="row"><button class="btn primary" data-act="saveCaption">Save caption</button><button class="btn" data-act="cancelCaption">Cancel</button></div>';
    } else {
      cap = '<div class="caption">' + esc(x.caption || "No caption yet.") + ((x.hashtags || []).length ? '<div class="tags">' + esc(x.hashtags.join(" ")) + "</div>" : "") + (x.firstComment ? '<div class="fc"><b>First comment:</b> ' + esc(x.firstComment) + "</div>" : "") + '</div><div class="row">' + (S.readOnly ? "" : '<button class="btn sm" data-act="editCaption">Edit caption</button>') + '<button class="btn sm" data-act="copyCaption">Copy caption</button></div>';
    }

    var checks = (x.checklist || []).map(function (ck, i) {
      return '<label class="check' + (ck.done ? " done" : "") + '"><input type="checkbox" data-act="toggleCheck" data-index="' + i + '"' + (ck.done ? " checked" : "") + "><span>" + esc(ck.text) + "</span></label>";
    }).join("") || '<p class="muted" style="margin:0;font-size:13px">Nothing to confirm for this post.</p>';

    return '<div class="dnav"><div class="row"><button class="icon-btn" data-act="prevPost" aria-label="Previous post" ' + (idx <= 0 ? "disabled" : "") + ">" + ICON.left + '</button><span class="label">Post ' + (idx + 1) + " of " + ps.length + " · " + fmtDay(x.date) + (x.time ? " · " + fmtTime(x.time) : "") + '</span><button class="icon-btn" data-act="nextPost" aria-label="Next post" ' + (idx >= ps.length - 1 ? "disabled" : "") + ">" + ICON.right + '</button></div><span class="pill ' + x.status + '"><i class="dot ' + x.status + '"></i>' + STATUS[x.status] + "</span></div>" +
      '<div class="dtop"><button class="cover' + (tall ? " tall" : "") + '" data-act="lightbox" data-index="0" aria-label="Enlarge cover">' + thumbImg(x, 0, 480, "", "Cover of " + x.title) + "</button>" +
      '<div class="dmeta"><div class="row"><span class="label">' + fmtDay(x.date) + "</span><span class=\"pill pillar\">" + esc(x.pillar) + "</span></div><h3>" + esc(x.title) + '</h3><div class="fmtline">' + formatLine(x) + "</div>" +
      (x.hook ? '<div><span class="label">Hook</span><div style="font-weight:600">' + esc(x.hook) + "</div></div>" : "") +
      '<div class="row" data-agency><button class="link-btn" data-act="openEditor">Edit this post in design tool</button><span class="muted">·</span><button class="link-btn" data-act="downloadPost">Download slides + caption</button></div>' +
      '<p class="concept">' + esc(x.concept || "") + "</p>" +
      '<div class="why"><div><b>Why:</b> ' + esc(x.why || "No reason recorded.") + "</div>" + (x.inspiredBy ? "<div><b>Inspired by:</b> " + esc(x.inspiredBy) + "</div>" : "") + (c.demo ? '<div class="muted" style="font-size:11px">Numbers are demo data for this sample client.</div>' : "") + "</div>" +
      (x.movedFrom ? '<div class="moved">Moved from ' + fmtDay(x.movedFrom) + (S.readOnly ? "" : ' · <button class="link-btn" data-act="putBack" style="color:inherit">Put it back</button>') + "</div>" : "") +
      '<div data-agency><button class="btn danger sm" data-act="deletePost">Delete post</button></div>' +
      "</div></div>" +
      '<div class="sub"><div class="label"><span>' + (x.format === "carousel" ? "Slides · tap to enlarge" + (S.readOnly ? "" : ", drag to reorder") : x.format === "reel" ? "Reel cover" : "Design") + '</span></div><div class="strip" data-keep-scroll="strip">' + strip + "</div></div>" +
      shots +
      '<div class="sub"><div class="label"><span>Caption</span></div>' + cap + "</div>" +
      '<div class="sub"><div class="label"><span>Before this goes out</span>' + (S.readOnly ? "" : '<button class="btn sm ghost" data-act="addCheck">+ Item</button>') + '</div><div class="checks">' + checks + "</div></div>" +
      '<div class="sub" data-agency><div class="label"><span>Move to another day</span></div><div class="row"><label class="sr" for="move-day">New day</label><select id="move-day" style="max-width:220px">' + dayOpts + '</select><button class="btn" data-act="moveToDay">Move</button></div></div>' +
      approvalHtml(x);
  }

  function draft(k, v) { return Object.prototype.hasOwnProperty.call(S.drafts, k) ? S.drafts[k] : v; }

  function approvalHtml(x) {
    var reel = x.format === "reel";
    var btns = "";
    if (x.status === "draft") btns = (S.readOnly ? "" : '<button class="btn primary" data-act="sendForApproval">Send for approval</button>') + '<button class="btn ok" data-act="approve">' + (reel ? "Approve shot list" : "Approve") + '</button><button class="btn warn" data-act="openRequest">Request changes</button>';
    else if (x.status === "awaiting" || x.status === "changes") btns = '<button class="btn ok" data-act="approve">' + (reel ? "Approve shot list" : "Approve") + '</button><button class="btn warn" data-act="openRequest">' + (x.status === "changes" ? "Add another change" : "Request changes") + "</button>";
    else if (x.status === "approved") btns = '<button class="btn" data-act="unapprove">Undo approval</button><button class="btn warn" data-act="openRequest">Request changes</button>' + (S.readOnly ? "" : '<button class="btn" data-act="markScheduled">Mark scheduled</button>');
    else if (x.status === "scheduled") btns = S.readOnly ? "" : '<button class="btn" data-act="markPosted">Mark posted</button><button class="btn ghost" data-act="backToApproved">Back to approved</button>';
    else if (x.status === "posted") btns = S.readOnly ? "" : '<button class="btn ghost" data-act="backToApproved">Not posted yet</button>';
    var form = S.requestOpen ? '<div class="field"><span>What should change? Be specific: ' + esc(reviser()) + ' uses this note for the next revision.</span><textarea id="req-note" rows="3" placeholder="e.g. Swap the second slide for a photo of the founder, and make the hook shorter.">' + esc(draft("req", "")) + '</textarea></div><div class="row" style="justify-content:flex-start"><button class="btn primary" data-act="submitRequest">Save request</button><button class="btn" data-act="cancelRequest">Cancel</button></div>' : "";
    var reqs = (x.changeRequests || []).slice().reverse().map(function (r) {
      var i = x.changeRequests.indexOf(r);
      return '<div class="req' + (r.resolved ? " resolved" : "") + '">' + esc(r.note) + "<small>" + esc(r.by || "") + " · " + fmtStamp(r.at) + " · " + (r.resolved ? "Resolved" + (r.reply ? ": " + esc(r.reply) : "") : "Open") + (S.readOnly ? "" : ' · <button class="link-btn" data-act="' + (r.resolved ? "reopenReq" : "resolveReq") + '" data-id="' + x.id + '" data-index="' + i + '">' + (r.resolved ? "Reopen" : "Mark resolved") + "</button>") + "</small></div>";
    }).join("");
    var label = x.status === "approved" ? (reel ? "Shot list approved. Film it, then edit in Reel Studio." : "Approved. Ready to export to " + (SCHEDULERS[(client() || {}).scheduler] || "the scheduler") + ".") :
      x.status === "changes" ? "Changes requested. " + reviser() + " will revise this post." :
      x.status === "scheduled" ? "In the scheduler, auto-post off." :
      x.status === "posted" ? "Posted." : x.status === "draft" ? "Draft. Not yet sent for approval." : "Waiting for your approval.";
    return '<div class="approve" id="approval"><div class="row"><div><div class="label">Approval</div><div style="font-weight:600">' + esc(label) + '</div></div><div class="row">' + btns + "</div></div>" + form + (reqs ? '<div class="sub"><div class="label">Change requests</div>' + reqs + "</div>" : "") + "</div>";
  }

  // ---------------------------------------------------------------- sidebar
  var ACT = {
    sent: ["Ready for review", "awaiting"], revised: ["Changes made", "approved"], approved: ["Approved", "approved"], unapproved: ["Approval undone", "awaiting"],
    change_requested: ["Changes requested", "changes"], scheduled: ["Scheduled", "approved"], posted: ["Live on Instagram", "approved"],
  };
  function updatesHtml(c) {
    if (!WP || !c) return "";
    var list = WP.activity(c.id).slice(0, 12);
    var items = list.map(function (a) {
      var t = ACT[a.type] || [a.type, "draft"];
      var exists = allClientPosts().some(function (x) { return x.id === a.post_id; });
      return '<li class="upd"><i class="dot ' + t[1] + '" aria-hidden="true"></i><div style="min-width:0"><div><b>' + esc(t[0]) + "</b> · " + (exists ? '<button class="link-btn" data-act="select" data-id="' + esc(a.post_id) + '" data-scroll="1">' + esc(a.title) + "</button>" : esc(a.title)) + "</div>" +
        (a.detail ? '<div class="muted upd-d">' + esc(a.detail) + "</div>" : "") + '<div class="muted upd-m">' + esc(a.actor_name || "") + (a.actor_name ? " · " : "") + fmtStamp(a.created_at) + "</div></div></li>";
    }).join("");
    return '<div class="card" id="updates"><div class="label" style="margin-bottom:4px">Latest updates</div>' + (items ? '<ul class="upds">' + items + "</ul>" : '<p class="muted" style="margin:0;font-size:13px">Approvals, change requests and scheduling show up here as they happen.</p>') + "</div>";
  }
  function sidebarHtml(c, p, ps) {
    var awaiting = ps.filter(function (x) { return x.status === "awaiting"; });
    var open = openRequests(ps);
    var auto = [];
    if (awaiting.length) auto.push({ id: "auto-await", text: awaiting.length + (awaiting.length === 1 ? " post is" : " posts are") + " waiting for your approval", go: "awaiting", goLabel: "Go to the posts", hint: "Approve all the " + monthName(p.month) + " carousels, I'll review the reels myself.", due: null, auto: true });
    if (open) auto.push({ id: "auto-req", text: open + " change request" + (open === 1 ? " is" : "s are") + " waiting for " + (S.readOnly ? esc(agencyName()) : "Claude"), go: "requests", goLabel: "Open the inbox", hint: "/revise all open requests for " + c.name, due: null, auto: true });
    var todos = auto.concat((p.todos || []).slice().sort(function (a, b) { return (a.done - b.done) || String(a.due || "").localeCompare(String(b.due || "")); }));
    var t = today();
    var todoHtml = todos.map(function (td) {
      var late = td.due && !td.done && td.due < t;
      var go = td.auto ? '<button class="link-btn go" data-act="todoGo" data-go="' + td.go + '">' + td.goLabel + " →</button>" : td.postId ? '<button class="link-btn go" data-act="select" data-id="' + esc(td.postId) + '" data-scroll="1">Open the post →</button>' : "";
      return '<div class="todo' + (td.done ? " done" : "") + '">' + (td.auto ? '<span aria-hidden="true" style="color:var(--accent);font-weight:700">→</span>' : '<input type="checkbox" data-act="toggleTodo" data-id="' + esc(td.id) + '"' + (td.done ? " checked" : "") + (S.readOnly ? " disabled" : "") + ' aria-label="Done: ' + esc(td.text) + '">') +
        '<div style="min-width:0">' + (td.due ? '<div class="due' + (late ? " late" : "") + '">' + (late ? "Overdue · " : "By ") + fmtShort(td.due) + "</div>" : "") + '<div class="tx">' + esc(td.text) + "</div>" + go +
        (td.hint && !S.readOnly ? '<div class="hint">Or tell Claude: <q>' + esc(td.hint) + '</q> <button class="link-btn" data-act="copyCmd" data-cmd="' + esc(td.hint) + '" style="font-size:11px">Copy</button></div>' : "") + "</div></div>";
    }).join("") || '<p class="muted" style="margin:0">Nothing to do. Nice.</p>';

    var pillars = c.pillars || [];
    var total = ps.length;
    var maxCount = Math.max(1, total * Math.max.apply(null, pillars.map(function (x) { return x.targetPercent / 100; }).concat([0.01])) * 1.4, Math.max.apply(null, pillars.map(function (pl) { return ps.filter(function (x) { return x.pillar === pl.name; }).length; }).concat([1])));
    var bars = pillars.map(function (pl) {
      var n = ps.filter(function (x) { return x.pillar === pl.name; }).length;
      var target = Math.round(pl.targetPercent / 100 * total);
      var col = pl.color || "var(--accent)";
      return '<div class="bar"><span>' + esc(pl.name) + '</span><span class="num muted">' + n + " / " + target + '</span><div class="track" role="img" aria-label="' + esc(pl.name) + ": " + n + " posts, target " + target + '"><div class="fill" style="width:' + Math.min(100, n / maxCount * 100) + "%;background:" + esc(col) + '"></div><span class="target" style="left:' + Math.min(100, target / maxCount * 100) + '%"></span></div></div>';
    }).join("");
    var other = ps.filter(function (x) { return !pillars.some(function (pl) { return pl.name === x.pillar; }); }).length;

    return '<div class="card"><details class="how" id="how"' + (lsGet("msp:how", true) ? " open" : "") + '><summary>How this page works</summary><ol>' +
      "<li>" + (WP && S.readOnly ? esc(agencyName()) : "Claude") + " plans next month from what worked on " + esc(c.handle) + "'s feed, the brand kit and the key dates.</li>" +
      "<li>Open each post below. Approve it, or press <b>Request changes</b> and say what to change. " + (S.readOnly ? esc(agencyName()) + " reads your note and sends the post back when it's updated." : "Claude reads your note when it revises.") + "</li>" +
      "<li>Drag posts on the calendar or the grid to change days.</li>" +
      "<li>Approved posts are exported to " + esc(SCHEDULERS[c.scheduler] || "the scheduler") + " with auto-post off. Reels go to Reel Studio for editing.</li>" +
      "<li>Every change saves automatically.</li></ol></details></div>" +
      '<div class="card"><div class="label" style="margin-bottom:6px">Month</div><label class="sr" for="month-side">Month</label><select id="month-side" data-change="month">' + monthOptions(p.month) + '</select><p class="muted" style="font-size:12px;margin:6px 0 0">Switch months here. Past plans stay saved.</p></div>' +
      '<div class="card"><div class="label" style="margin-bottom:4px">To do this month</div>' + todoHtml + "</div>" +
      updatesHtml(c) +
      '<div class="card"><div class="label">Pillar mix</div><p class="muted" style="font-size:12px;margin:4px 0 0">Posts this month against the target. The line marks the target.</p>' + bars + (other ? '<p class="muted" style="font-size:12px">' + other + " post(s) use a pillar that isn't in Settings.</p>" : "") + "</div>";
  }

  // ---------------------------------------------------------------- grid & calendar pages
  function gridPage() {
    var c = client(), p = plan(), ps = posts();
    if (!p) return '<div class="card empty"><h3>No plan for this month</h3></div>';
    return '<div style="max-width:980px;margin:0 auto"><div class="label">' + esc(c.name) + '</div><h1 class="page-title">Instagram grid</h1><p class="muted" style="margin:0 0 18px">How ' + esc(monthLabel(p.month)) + " sits on top of the feed. Tap a planned tile to open the post." + (S.readOnly ? "" : " Drag one tile onto another to swap their days.") + "</p>" +
      '<div class="row" style="margin-bottom:16px"><label class="sr" for="month-grid">Month</label><select id="month-grid" data-change="month" style="max-width:220px">' + monthOptions(p.month) + "</select></div>" + phoneHtml(c, p, ps) + "</div>";
  }
  function calendarPage() {
    var c = client(), p = plan(), ps = posts();
    if (!p) return '<div class="card empty"><h3>No plan for this month</h3></div>';
    return '<div class="label">' + esc(c.name) + '</div><h1 class="page-title">Calendar</h1><div class="row" style="margin-bottom:16px"><label class="sr" for="month-cal">Month</label><select id="month-cal" data-change="month" style="max-width:220px">' + monthOptions(p.month) + '</select><button class="btn primary" data-act="addPost" data-agency>+ Add a post</button></div><div class="card">' + calendarHtml(p, ps, true) + "</div>";
  }

  // ---------------------------------------------------------------- reel studio
  function reelsPage() {
    var c = client();
    var list = (S.reelScope === "month" ? posts().map(function (x) { return Object.assign({}, x, { planId: plan() && plan().id }); }) : allClientPosts()).filter(function (x) { return x.format === "reel"; });
    var cards = list.map(function (x) {
      var clips = (x.clips || []).map(function (cl, i) {
        var src = esc(imgSrc(cl.assetId));
        var media = /^video\//.test(cl.type || "") ? '<video src="' + src + '" controls preload="metadata" playsinline></video>' : '<img src="' + src + '" alt="' + esc(cl.name) + '">';
        return '<div class="clipcard">' + media + '<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(cl.name) + '</span><button class="icon-btn x" data-act="removeClip" data-id="' + x.id + '" data-index="' + i + '" aria-label="Remove clip ' + esc(cl.name) + '" style="width:24px;height:24px">×</button></div>';
      }).join("");
      var shotSum = (x.shotList || []).map(function (s) { return "<li>" + esc(s.seconds) + " s · " + esc(s.shot) + (s.onScreenText ? ' <span class="muted">“' + esc(s.onScreenText) + "”</span>" : "") + "</li>"; }).join("");
      return '<article class="card reel">' + thumbImg(x, 0, 220, "", "Cover of " + x.title) + '<div style="min-width:0;display:flex;flex-direction:column;gap:10px">' +
        '<div class="row" style="justify-content:space-between"><span class="label">' + fmtDay(x.date) + '</span><span class="pill ' + x.status + '">' + STATUS[x.status] + "</span></div>" +
        '<h3 style="font-size:22px">' + esc(x.title) + "</h3>" +
        '<div class="seg" role="group" aria-label="Reel progress">' + REEL_STATES.map(function (st) { return '<button data-act="reelStatus" data-id="' + x.id + '" data-state="' + st + '" aria-pressed="' + ((x.reelStatus || "to film") === st) + '">' + st[0].toUpperCase() + st.slice(1) + "</button>"; }).join("") + "</div>" +
        '<details><summary class="label" style="cursor:pointer">Shot list · ' + (x.shotList || []).length + " clips</summary><ol style=\"margin:8px 0 0;padding-left:18px;font-size:13px\">" + shotSum + "</ol>" + (x.audio ? '<p style="font-size:13px;margin:8px 0 0"><b>Audio:</b> ' + esc(x.audio) + "</p>" : "") + "</details>" +
        '<div class="field"><span>Clips</span><div class="clips">' + (clips || '<span class="muted" style="font-size:13px">No clips yet.</span>') + "</div>" +
        (caps.assets || S.mode === "local" ? '<label class="btn sm" style="align-self:start;margin-top:6px">Upload clips<input type="file" accept="video/*,image/*" multiple hidden data-upload="clip" data-id="' + x.id + '"></label>' : '<span class="muted" style="font-size:12px">Uploading needs edit access to this page.</span>') + "</div>" +
        '<div class="field"><span>Notes for the editor</span><textarea rows="3" id="reelnote-' + x.id + '" data-reelnote="' + x.id + '" placeholder="Cuts, music timing, captions to burn in…">' + esc(x.reelNotes || "") + "</textarea></div>" +
        '<button class="link-btn" data-act="openPost" data-id="' + x.id + '" style="align-self:start">Open post in the plan →</button>' +
        "</div></article>";
    }).join("");
    return '<div class="label">' + esc(c.name) + '</div><h1 class="page-title">Reel Studio</h1><p class="muted" style="margin:0 0 16px">Every reel in the plan, from filming to ready. Upload clips (up to 20 MB each) and leave notes for the editor.</p>' +
      '<div class="row" style="margin-bottom:16px"><div class="seg" role="group" aria-label="Which reels"><button data-act="reelScope" data-scope="month" aria-pressed="' + (S.reelScope === "month") + '">' + esc(S.month ? monthLabel(S.month) : "This month") + '</button><button data-act="reelScope" data-scope="all" aria-pressed="' + (S.reelScope === "all") + '">All months</button></div></div>' +
      (cards ? '<div class="reels">' + cards + "</div>" : '<div class="card empty"><h3>No reels here</h3><p>Reels in the plan show up here for filming and editing.</p></div>');
  }

  // ---------------------------------------------------------------- requests inbox
  function requestsPage() {
    var c = client();
    var items = [];
    allClientPosts().forEach(function (x) { (x.changeRequests || []).forEach(function (r, i) { items.push({ post: x, r: r, i: i }); }); });
    items.sort(function (a, b) { return String(b.r.at).localeCompare(String(a.r.at)); });
    var nOpen = items.filter(function (it) { return !it.r.resolved; }).length;
    var shown = items.filter(function (it) { return S.inboxFilter === "all" ? true : S.inboxFilter === "open" ? !it.r.resolved : it.r.resolved; });
    var rows = shown.map(function (it) {
      var x = it.post, r = it.r;
      var cmd = "/revise " + x.id + ' "' + r.note.replace(/"/g, "'") + '"';
      return '<div class="reqcard">' + thumbImg(x, 0, 120, "", "") + '<div style="min-width:0"><div class="row"><b>' + esc(x.title) + '</b><span class="pill ' + (r.resolved ? "approved" : "changes") + '">' + (r.resolved ? "Resolved" : "Open") + '</span></div><div class="muted" style="font-size:12px">' + fmtDay(x.date) + " · " + FORMAT[x.format] + " · " + esc(monthLabel(x._month)) + '</div><p class="note">' + esc(r.note) + '</p><div class="muted" style="font-size:12px">' + esc(r.by || "") + " · " + fmtStamp(r.at) + (r.resolved && r.reply ? " · Claude: " + esc(r.reply) : "") + "</div></div>" +
        '<div class="acts"><button class="btn sm" data-act="openPost" data-id="' + x.id + '">Open post</button>' + (r.resolved ? '<button class="btn sm ghost" data-act="reopenReq" data-id="' + x.id + '" data-index="' + it.i + '">Reopen</button>' : '<button class="btn sm" data-act="copyCmd" data-cmd="' + esc(cmd) + '">Copy /revise</button><button class="btn sm ghost" data-act="resolveReq" data-id="' + x.id + '" data-index="' + it.i + '">Mark resolved</button>') + "</div></div>";
    }).join("");
    return '<div class="label">' + esc(c.name) + '</div><h1 class="page-title">Requests inbox</h1><p class="muted" style="margin:0 0 16px">Every change request from approvals. Claude applies open requests when you run <code class="cmd">/revise</code>, then marks them resolved.</p>' +
      '<div class="row" style="margin-bottom:16px"><div class="seg" role="group" aria-label="Filter">' + [["open", "Open (" + nOpen + ")"], ["resolved", "Resolved (" + (items.length - nOpen) + ")"], ["all", "All (" + items.length + ")"]].map(function (f) { return '<button data-act="inboxFilter" data-filter="' + f[0] + '" aria-pressed="' + (S.inboxFilter === f[0]) + '">' + f[1] + "</button>"; }).join("") + "</div>" +
      (nOpen ? '<button class="btn" data-act="copyCmd" data-cmd="/revise all open requests for ' + esc(c.name) + '">Copy command: revise all</button>' : "") + "</div>" +
      '<div class="card">' + (rows || '<div class="empty"><h3>' + (S.inboxFilter === "open" ? "No open requests" : "Nothing here") + "</h3><p>When someone presses Request changes on a post, the note shows up here.</p></div>") + "</div>";
  }

  // ---------------------------------------------------------------- settings
  function setupPage() {
    var c = client();
    var k = c.brandKit;
    var col = k.colors;
    var fontSel = function (id, val) { var list = FONT_CHOICES.indexOf(val) < 0 ? [val].concat(FONT_CHOICES) : FONT_CHOICES; return '<select id="' + id + '" data-set="brandKit.fonts.' + (id === "f-head" ? "heading" : "body") + '">' + list.map(function (f) { return '<option' + (f === val ? " selected" : "") + ">" + esc(f) + "</option>"; }).join("") + "</select>"; };
    var pillarSum = (c.pillars || []).reduce(function (a, p) { return a + Number(p.targetPercent || 0); }, 0);
    var link = clientLink(c);
    var clientsList = S.clients.map(function (x) { return '<div class="clientrow"><div class="row" style="gap:10px"><span style="width:32px;height:32px;display:inline-block;border-radius:10px;overflow:hidden">' + logoHtml(x, 13) + "</span><div><b>" + esc(x.name) + '</b><div class="muted" style="font-size:12px">' + esc(x.handle) + (x.demo ? " · sample" : "") + "</div></div></div><div class=\"row\">" + (x.id === S.clientId ? '<span class="pill approved">Current</span>' : '<button class="btn sm" data-act="switchClient" data-id="' + x.id + '">Switch</button>') + '<button class="btn sm danger" data-act="deleteClient" data-id="' + x.id + '">Delete</button></div></div>'; }).join("");
    var readNote = S.canAdmin ? "" : '<div class="banner warn">You can view settings, but only editors of this page can change them.</div>';
    return '<div class="label">' + esc(c.name) + '</div><h1 class="page-title">Settings</h1><p class="muted" style="margin:0 0 16px">Changes save as you go and update every slide design. Claude reads these when it plans and designs.</p>' + readNote +
      '<div class="settings">' +
      '<section class="card"><h3>Client profile</h3><div class="grid2">' +
      field("Name", "name", c.name) + field("Instagram handle", "handle", c.handle) + field("Category", "category", c.category) + field("Website link", "link", c.link) +
      field("Followers", "followers", c.followers, "number") + field("Following", "following", c.following, "number") + field("Posts on profile", "postsCount", c.postsCount, "number") + field("City", "city", c.city) +
      "</div>" + area("Bio", "bio", c.bio, 3) + area("Audience", "audience", c.audience, 2) + area("Offer", "offer", c.offer, 2) + area("Competitors (one per line)", "competitors", (c.competitors || []).join("\n"), 2, "list") + area("Accounts to watch weekly (one per line)", "admiredAccounts", (c.admiredAccounts || []).join("\n"), 2, "list") + "</section>" +
      '<section class="card"><h3>Brand kit</h3><div class="swatches">' + ["primary", "secondary", "background", "text", "accent"].map(function (n) { return '<label>' + n[0].toUpperCase() + n.slice(1) + '<input type="color" id="col-' + n + '" data-set="brandKit.colors.' + n + '" value="' + esc(col[n]) + '"></label>'; }).join("") + "</div>" +
      '<div class="grid2"><label class="field"><span>Heading font</span>' + fontSel("f-head", k.fonts.heading) + '</label><label class="field"><span>Body font</span>' + fontSel("f-body", k.fonts.body) + "</label></div>" +
      '<div class="field"><span>Logo</span><div class="row"><span style="width:56px;height:56px;display:inline-block;border-radius:14px;overflow:hidden">' + logoHtml(c, 20) + '</span><label class="btn sm">Upload logo<input type="file" accept="image/*" hidden data-upload="logo"></label>' + (k.logo ? '<button class="btn sm danger" data-act="removeLogo">Remove</button>' : '<span class="muted" style="font-size:12px">No logo: slides use a monogram.</span>') + "</div></div>" +
      area("Brand voice", "brandKit.voice", k.voice, 3) + area("Do (one per line)", "brandKit.dos", (k.dos || []).join("\n"), 4, "list") + area("Don't (one per line)", "brandKit.donts", (k.donts || []).join("\n"), 4, "list") +
      '<label class="check"><input type="checkbox" id="hinglish" data-set="brandKit.hinglish" data-type="bool"' + (k.hinglish ? " checked" : "") + "><span>Write captions in Hinglish by default</span></label>" +
      '<div class="field"><span>Preview</span><div class="row">' + thumbImg({ id: "preview", format: "carousel", pillar: (c.pillars[0] || {}).name || "Pillar", title: "Preview", slides: [{ order: 1, text: "Your brand, on a slide\nThis is how covers look", layout: "cover" }, { order: 2, text: "A content slide\nBody text in the body font.", layout: "content" }, { order: 3, text: "Save this post\nThe call-to-action slide", layout: "cta" }] }, 0, 240, "", "Cover preview").replace("<img", '<img style="width:31%;border-radius:10px"') + thumbImg({ id: "preview", format: "carousel", pillar: "", title: "Preview", slides: [{ order: 1, text: "", layout: "cover" }, { order: 2, text: "A content slide\nBody text in the body font.", layout: "content" }, { order: 3, text: "Save this post\nThe call-to-action slide", layout: "cta" }] }, 1, 240, "", "Content preview").replace("<img", '<img style="width:31%;border-radius:10px"') + thumbImg({ id: "preview", format: "carousel", pillar: "", title: "Preview", slides: [{ order: 1, text: "", layout: "cover" }, { order: 2, text: "", layout: "content" }, { order: 3, text: "Save this post\nThe call-to-action slide", layout: "cta" }] }, 2, 240, "", "CTA preview").replace("<img", '<img style="width:31%;border-radius:10px"') + "</div></div></section>" +
      '<section class="card"><h3>Pillars and targets</h3><p class="muted" style="margin:0;font-size:13px">Targets are a share of each month\'s posts. They should add up to 100%. Now: <b class="num" style="color:' + (pillarSum === 100 ? "var(--ok)" : "var(--warn)") + '">' + pillarSum + "%</b></p>" +
      (c.pillars || []).map(function (p, i) { return '<div class="prow-set"><input type="text" id="pil-name-' + i + '" data-pillar="' + i + '" data-field="name" value="' + esc(p.name) + '" aria-label="Pillar name"><input type="number" min="0" max="100" id="pil-t-' + i + '" data-pillar="' + i + '" data-field="targetPercent" value="' + esc(p.targetPercent) + '" aria-label="Target percent"><input type="color" id="pil-c-' + i + '" data-pillar="' + i + '" data-field="color" value="' + esc(p.color || "#3B1A6B") + '" aria-label="Pillar colour"><button class="icon-btn" data-act="removePillar" data-index="' + i + '" aria-label="Remove pillar ' + esc(p.name) + '">×</button></div>'; }).join("") +
      '<button class="btn sm" data-act="addPillar" style="align-self:start">+ Pillar</button>' +
      '<h3 style="margin-top:10px">Posting</h3><div class="grid2"><label class="field"><span>Posts per week</span><input type="number" min="1" max="14" id="ppw" data-set="postingFrequency.postsPerWeek" data-type="int" value="' + esc(c.postingFrequency.postsPerWeek) + '"></label><label class="field"><span>Best times (from /analyze-feed)</span><input type="text" id="besttimes" data-set="postingFrequency.bestTimes" data-type="csv" value="' + esc((c.postingFrequency.bestTimes || []).join(", ")) + '" placeholder="Tue 19:30, Sun 11:00"></label></div>' +
      '<h3 style="margin-top:10px">Scheduler</h3><div class="seg" role="group" aria-label="Scheduler">' + Object.keys(SCHEDULERS).map(function (s) { return '<button data-act="setScheduler" data-val="' + s + '" aria-pressed="' + (c.scheduler === s) + '">' + SCHEDULERS[s] + "</button>"; }).join("") + '</div><p class="muted" style="font-size:12px;margin:0">Exports always have auto-post off. You confirm each post in the scheduler.</p></section>' +
      (WP ? '<section class="card"><h3>Client access</h3><p class="muted" style="margin:0;font-size:13px">Clients log in at this address with their own account and see only their own plans: posts you have sent for approval, never drafts. They can approve or request changes, nothing else, and they get an email (and WhatsApp, if set up) when posts are ready, changed or scheduled.</p>' +
      '<div class="copybox"><label class="sr" for="cv-link">Login address</label><input type="text" id="cv-link" readonly value="' + esc(WP.config.appUrl) + '"><button class="btn sm" data-act="copyClientLink">Copy</button></div><div class="row"><button class="btn sm" data-act="openClientView">Preview what the client sees</button>' + (WP.config.adminUrl ? '<a class="btn sm" href="' + esc(WP.config.adminUrl) + '&tab=people">Add client logins</a>' : "") + "</div></section>" :
      '<section class="card"><h3>Client view</h3><p class="muted" style="margin:0;font-size:13px">A read-only version of this plan. The client can approve posts or request changes, nothing else. Share this page with the client as a <b>Contributor</b>, then send them this link.</p>' +
      '<div class="copybox"><label class="sr" for="cv-link">Client view link</label><input type="text" id="cv-link" readonly value="' + esc(link) + '"><button class="btn sm" data-act="copyClientLink">Copy</button></div><div class="row"><button class="btn sm" data-act="openClientView">Preview client view</button></div>' +
      '<label class="field"><span>Page link on claude.ai (paste once, used to build the client link)</span><input type="text" id="art-url" data-setting="artifactUrl" value="' + esc(S.settings.artifactUrl || "") + '" placeholder="https://claude.ai/artifact/…"></label></section>') +
      '<section class="card"><h3>Clients</h3><div>' + clientsList + '</div><button class="btn sm primary" data-act="newClient" style="align-self:start">+ Add a client</button></section>' +
      '<section class="card"><h3>Agency and data</h3><div class="grid2"><label class="field"><span>Agency name</span><input type="text" id="ag-name" data-setting="agencyName" value="' + esc(S.settings.agencyName || "") + '"></label><label class="field"><span>Your name (for the avatar)</span><input type="text" id="ag-user" data-setting="userName" value="' + esc(S.settings.userName || "") + '"></label></div>' +
      '<div class="row"><button class="btn sm" data-act="backup">Download backup (.json)</button><label class="btn sm">Restore from backup<input type="file" accept="application/json,.json" hidden data-upload="backup"></label><button class="btn sm" data-act="loadDemo">Load sample client</button></div>' +
      '<p class="muted" style="font-size:12px;margin:0">Saved ' + (WP ? "on your WordPress site, shared live with your team and clients." : S.mode === "db" ? "on claude.ai, shared with everyone who can open this page." : "in this browser only (local mode).") + "</p></section>" +
      "</div>";
    function field(label, path, val, type) { return '<label class="field"><span>' + label + '</span><input type="' + (type || "text") + '" id="cf-' + path + '" data-set="' + path + '"' + (type === "number" ? ' data-type="intnull" min="0"' : "") + ' value="' + esc(val == null ? "" : val) + '"></label>'; }
    function area(label, path, val, rows, kind) { return '<label class="field"><span>' + label + '</span><textarea id="cf-' + path.replace(/\./g, "-") + '" rows="' + rows + '" data-set="' + path + '"' + (kind ? ' data-type="' + kind + '"' : "") + ">" + esc(val || "") + "</textarea></label>"; }
  }
  function clientLink(c) {
    var base = (S.settings.artifactUrl || "").split("#")[0];
    return (base || "[page link]") + "#client-view-" + c.id;
  }

  // ================================================================ modals: add post, editor, lightbox, client menu
  function addPostModal() {
    var c = client(), p = plan();
    var dayOpts = "";
    var used = {}; posts().forEach(function (x) { used[x.date] = (used[x.date] || 0) + 1; });
    for (var d = 1; d <= daysIn(p.month); d++) { var dd = p.month + "-" + String(d).padStart(2, "0"); dayOpts += '<option value="' + dd + '">' + fmtDay(dd) + (used[dd] ? " (" + used[dd] + " planned)" : "") + "</option>"; }
    openModal('<form class="modal" id="add-form"><h2>Add a post</h2><div class="grid2"><label class="field"><span>Day</span><select id="np-date" required>' + dayOpts + '</select></label><label class="field"><span>Time</span><input type="time" id="np-time" value="19:30" required></label>' +
      '<label class="field"><span>Format</span><select id="np-format">' + Object.keys(FORMAT).map(function (f) { return '<option value="' + f + '">' + FORMAT[f] + "</option>"; }).join("") + '</select></label><label class="field"><span>Pillar</span><select id="np-pillar">' + c.pillars.map(function (pl) { return "<option>" + esc(pl.name) + "</option>"; }).join("") + "</select></label></div>" +
      '<label class="field"><span>Title</span><input type="text" id="np-title" required maxlength="90" placeholder="e.g. Meet the makers: Priya" autofocus></label><label class="field"><span>Hook (first line people see)</span><input type="text" id="np-hook" maxlength="140"></label><label class="field"><span>Concept</span><textarea id="np-concept" rows="3"></textarea></label>' +
      '<p class="muted" style="margin:0;font-size:12px">Starts as a draft with template slides. Edit the design and caption, then send it for approval. Or ask Claude to write it in full.</p><div class="foot"><button type="button" class="btn" data-act="closeModal">Cancel</button><button type="submit" class="btn primary">Add post</button></div></form>');
    document.getElementById("add-form").addEventListener("submit", function (e) {
      e.preventDefault();
      var f = function (id) { return document.getElementById(id).value; };
      var title = f("np-title").trim();
      if (!title) return;
      var fmt = f("np-format");
      var slides = fmt === "carousel" ? [{ order: 1, image: "", text: title + "\nSwipe →", layout: "cover" }, { order: 2, image: "", text: "Point one\nWrite the first idea here.", layout: "content" }, { order: 3, image: "", text: "Save this post\nTell us what you think below.", layout: "cta" }] :
        [{ order: 1, image: "", text: title, layout: R.defaultLayout({ format: fmt }, 0, 1) }];
      var post = {
        id: uid("p"), date: f("np-date"), time: f("np-time"), format: fmt, pillar: f("np-pillar"), title: title, hook: f("np-hook").trim(), concept: f("np-concept").trim(),
        why: "Added by hand.", inspiredBy: "", slides: slides, caption: "", hashtags: [], firstComment: "",
        shotList: fmt === "reel" ? [{ clip: 1, seconds: 3, shot: "Opening shot", onScreenText: title, broll: "" }, { clip: 2, seconds: 5, shot: "Main shot", onScreenText: "", broll: "" }, { clip: 3, seconds: 4, shot: "Closing shot", onScreenText: "", broll: "" }] : [],
        audio: "", checklist: fmt === "reel" ? [{ text: "Pick trending audio in the Instagram app", done: false }, { text: "Film it or send clips", done: false }] : [],
        status: "draft", changeRequests: [], movedFrom: null, reelStatus: fmt === "reel" ? "to film" : null, reelNotes: "", clips: [], feedOrder: null, actual: null,
      };
      closeModal();
      S.selectedId = post.id;
      commitPost(post, "Post added as a draft").then(function () { scrollToId("posts"); });
    });
  }

  var ed = null; // design editor state
  function openEditor(startIndex) {
    var x = selected(); if (!x) return;
    ed = { post: clone(x), i: startIndex || 0 };
    if (!ed.post.slides || !ed.post.slides.length) ed.post.slides = [{ order: 1, image: "", text: x.title, layout: R.defaultLayout(x, 0, 1) }];
    openModal('<div class="modal wide" id="editor"></div>', { onClose: function () { ed = null; } });
    drawEditor();
  }
  function drawEditor() {
    var box = document.getElementById("editor");
    if (!box || !ed) return;
    var x = ed.post, s = x.slides[ed.i], parts = R.splitText(s.text);
    var layouts = x.format === "reel" ? ["reelcover"] : x.format === "story" ? ["story"] : x.format === "single" ? ["single", "cover"] : ["cover", "content", "cta"];
    box.innerHTML = '<div class="row" style="justify-content:space-between"><div><div class="label">Design tool · ' + esc(FORMAT[x.format]) + '</div><h2>' + esc(x.title) + '</h2></div><button class="icon-btn" data-act="closeModal" aria-label="Close">×</button></div>' +
      '<div class="editor"><div class="thumbs">' + x.slides.map(function (sl, i) { return '<button data-act="edPick" data-index="' + i + '" aria-current="' + (i === ed.i) + '" aria-label="Slide ' + (i + 1) + '">' + thumbImg(x, i, 200, "", "") + "</button>"; }).join("") + (x.format === "carousel" && x.slides.length < 10 ? '<button class="btn sm" data-act="edAdd">+ Slide</button>' : "") + "</div>" +
      '<div><canvas id="ed-canvas" width="540" height="' + (R.sizeFor(x, s)[1] / 2) + '"></canvas></div>' +
      '<div style="display:flex;flex-direction:column;gap:12px"><label class="field"><span>Template</span><select id="ed-layout">' + layouts.map(function (l) { return '<option value="' + l + '"' + ((s.layout || R.defaultLayout(x, ed.i, x.slides.length)) === l ? " selected" : "") + ">" + { cover: "Cover", content: "Content", cta: "Call to action", single: "Single image", story: "Story 9:16", reelcover: "Reel cover 9:16" }[l] + "</option>"; }).join("") + "</select></label>" +
      '<label class="field"><span>Heading</span><input type="text" id="ed-head" value="' + esc(parts.heading) + '"></label><label class="field"><span>Body</span><textarea id="ed-body" rows="5">' + esc(parts.body) + "</textarea></label>" +
      '<div class="field"><span>Photo</span><div class="row"><label class="btn sm">' + (s.image ? "Replace photo" : "Add photo") + '<input type="file" accept="image/*" hidden data-upload="slide"></label>' + (s.image ? '<button class="btn sm danger" data-act="edRemoveImg">Remove photo</button>' : '<span class="muted" style="font-size:12px">No photo: brand artwork is used.</span>') + "</div></div>" +
      '<div class="row">' + (x.slides.length > 1 ? '<button class="btn sm danger" data-act="edDelete">Delete slide</button>' : "") + '<button class="btn sm" data-act="edDownload">Download this slide (PNG)</button></div>' +
      '<div class="row" style="margin-top:auto"><button class="btn" data-act="closeModal">Cancel</button><button class="btn primary" data-act="edSave">Save design</button></div></div></div>';
    edPreview();
    ["ed-head", "ed-body", "ed-layout"].forEach(function (id) {
      var el = document.getElementById(id);
      el.addEventListener(id === "ed-layout" ? "change" : "input", function () {
        var sl = ed.post.slides[ed.i];
        sl.text = document.getElementById("ed-head").value + (document.getElementById("ed-body").value.trim() ? "\n" + document.getElementById("ed-body").value : "");
        sl.layout = document.getElementById("ed-layout").value;
        edPreviewDebounced();
      });
    });
  }
  async function edPreview() {
    if (!ed) return;
    var cvEl = document.getElementById("ed-canvas");
    if (!cvEl) return;
    var size = R.sizeFor(ed.post, ed.post.slides[ed.i]);
    cvEl.height = Math.round(540 * size[1] / size[0]);
    var cv = await renderSlideCanvas(ed.post, ed.i, 540, client());
    var ctx = cvEl.getContext("2d");
    ctx.clearRect(0, 0, cvEl.width, cvEl.height);
    ctx.drawImage(cv, 0, 0);
  }
  var edPreviewDebounced = debounce(edPreview, 120);

  var lb = null;
  function openLightbox(i) {
    var x = selected(); if (!x) return;
    lb = { id: x.id, i: i };
    openModal('<div class="lightbox" id="lb"></div>', { onClose: function () { lb = null; } });
    drawLightbox();
  }
  async function drawLightbox() {
    var box = document.getElementById("lb"); if (!box || !lb) return;
    var x = selected(); if (!x) return;
    var n = (x.slides || []).length || 1;
    box.innerHTML = '<img id="lb-img" alt="Slide ' + (lb.i + 1) + " of " + n + '" src="' + BLANK + '"><div class="row"><button class="btn" data-act="lbPrev" ' + (lb.i <= 0 ? "disabled" : "") + ' aria-label="Previous slide">←</button><span class="pill" style="background:var(--surface)">' + (lb.i + 1) + " / " + n + '</span><button class="btn" data-act="lbNext" ' + (lb.i >= n - 1 ? "disabled" : "") + ' aria-label="Next slide">→</button><button class="btn" data-act="lbDownload">Download PNG</button><button class="btn" data-act="closeModal">Close</button></div>';
    var cv = await renderSlideCanvas(x, lb.i, 1080, client());
    var im = document.getElementById("lb-img");
    if (im) im.src = cv.toDataURL("image/png");
  }

  function canSwitch() { return !S.readOnly || (WP && !location.hash.match(/^#client-view-/) && S.clients.length > 1); }
  function clientMenu() {
    if (!canSwitch()) return;
    openModal('<div class="modal"><h2>Switch client</h2><div>' + S.clients.map(function (x) {
      return '<button class="prow" style="grid-template-columns:44px 1fr auto" data-act="switchClient" data-id="' + x.id + '" aria-current="' + (x.id === S.clientId) + '"><span style="width:44px;height:44px;display:inline-block;border-radius:12px;overflow:hidden">' + logoHtml(x, 16) + '</span><span><span class="t">' + esc(x.name) + '</span><span class="m">' + esc(x.handle) + (x.demo ? " · sample" : "") + "</span></span>" + (x.id === S.clientId ? '<span class="pill approved">Current</span>' : "") + "</button>";
    }).join("") + '</div><div class="foot">' + (S.readOnly ? "" : '<button class="btn" data-act="newClient">+ Add a client</button>') + '<button class="btn primary" data-act="closeModal">Done</button></div></div>');
  }
  function accountMenu() {
    if (!WP) return;
    var C = WP.config, me = C.me || {};
    openModal('<div class="modal"><h2>' + esc(me.name || "Your account") + '</h2><p class="muted" style="margin:0">' + esc(me.email || "") + " · " + (me.role === "team" ? esc(agencyName()) + " team" : "Client") + "</p>" +
      (me.role === "client" ? '<p style="margin:0;font-size:14px">You get an email when posts are ready for you, when changes are made and when posts are scheduled. To change how you are contacted, reply to any of those emails.</p>' : "") +
      '<div class="foot"><button class="btn" data-act="toggleTheme">' + (isDark() ? "Light" : "Dark") + ' mode</button>' + (C.adminUrl ? '<a class="btn" href="' + esc(C.adminUrl) + '">People &amp; notifications</a>' : "") + (C.profileUrl ? '<a class="btn" href="' + esc(C.profileUrl) + '">Profile</a>' : "") + '<a class="btn primary" href="' + esc(C.logoutUrl) + '">Log out</a></div></div>');
  }

  function newClientModal() {
    openModal('<form class="modal" id="nc-form"><h2>Add a client</h2><p class="muted" style="margin:0">Start with the basics. Fill in the rest in Settings, or ask Claude to run <code class="cmd">/setup-client</code> to interview you.</p><div class="grid2"><label class="field"><span>Name</span><input type="text" id="nc-name" required autofocus></label><label class="field"><span>Instagram handle</span><input type="text" id="nc-handle" required placeholder="@brand"></label><label class="field"><span>Category</span><input type="text" id="nc-cat" placeholder="e.g. Restaurant"></label><label class="field"><span>Plan month</span><input type="month" id="nc-month" value="' + addMonths(today().slice(0, 7), 1) + '" required></label></div><div class="foot"><button type="button" class="btn" data-act="closeModal">Cancel</button><button type="submit" class="btn primary">Add client</button></div></form>');
    document.getElementById("nc-form").addEventListener("submit", async function (e) {
      e.preventDefault();
      var name = document.getElementById("nc-name").value.trim();
      var handle = document.getElementById("nc-handle").value.trim().replace(/\s+/g, "");
      if (!name || !handle) return;
      if (handle[0] !== "@") handle = "@" + handle;
      var id = slug(name);
      if (S.clients.some(function (c) { return c.id === id; })) id = id + "-" + Math.random().toString(36).slice(2, 5);
      var month = document.getElementById("nc-month").value || addMonths(today().slice(0, 7), 1);
      var c = {
        id: id, name: name, handle: handle, bio: "", followers: null, following: null, postsCount: null, category: document.getElementById("nc-cat").value.trim(), link: "", city: "Mumbai", demo: false,
        audience: "", offer: "", competitors: [], admiredAccounts: [],
        brandKit: { colors: { primary: "#3B1A6B", secondary: "#8C6BB1", background: "#F7EFE8", text: "#251B33", accent: "#E8A13A" }, fonts: { heading: "Fraunces", body: "Inter" }, logo: "", voice: "", dos: [], donts: [], hinglish: false },
        pillars: [{ name: "Brand story", targetPercent: 25, color: "#3B1A6B" }, { name: "Launch & Sales", targetPercent: 30, color: "#E8A13A" }, { name: "Community", targetPercent: 20, color: "#2F8A57" }, { name: "Product", targetPercent: 25, color: "#8C6BB1" }],
        postingFrequency: { postsPerWeek: 4, bestTimes: [] }, scheduler: "planoly", recentPosts: [], insights: [], analyzedAt: null, dataSource: "No feed data yet. Run /analyze-feed.",
      };
      closeModal();
      try {
        await Store.saveClient(c);
        await Store.savePlan({ id: id + "--" + month, clientId: id, month: month, summary: "", keyDates: [], todos: [], report: null, createdAt: new Date().toISOString() });
        pendingMonth[id] = month;
        switchClient(id);
        location.hash = "setup";
        toast(name + " added");
      } catch (err) { writeFailed(err); }
    });
  }

  // ================================================================ export
  function csvCell(v) { v = String(v == null ? "" : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }
  function mediaNames(x) {
    var base = x.date + "_" + slug(x.title);
    var n = (x.slides || []).length;
    return (x.slides || []).map(function (s, i) { return base + (n > 1 ? "_" + String(i + 1).padStart(2, "0") : "") + ".png"; });
  }
  function fullCaption(x) { return (x.caption || "") + ((x.hashtags || []).length ? "\n\n" + x.hashtags.join(" ") : ""); }
  function captionTxt(x) {
    return x.title + "\n" + fmtDay(x.date) + (x.time ? " · " + fmtTime(x.time) : "") + " · " + FORMAT[x.format] + " · " + x.pillar + "\n\n" + "CAPTION\n" + fullCaption(x) + "\n\nFIRST COMMENT\n" + (x.firstComment || "—") + "\n";
  }
  async function downloadPost() {
    var x = selected(); if (!x) return;
    if (!window.JSZip) { toast("The ZIP library didn't load. Check your connection and reload."); return; }
    toast("Preparing " + (x.slides || []).length + " slide(s)…");
    var zip = new JSZip();
    var names = mediaNames(x);
    for (var i = 0; i < x.slides.length; i++) zip.file(names[i], await slidePng(x, i, client()));
    zip.file(x.date + "_" + slug(x.title) + "_caption.txt", captionTxt(x));
    var blob = await zip.generateAsync({ type: "blob" });
    await saveFile(x.date + "_" + slug(x.title) + ".zip", blob);
  }
  async function exportApproved(csvOnly) {
    var c = client(), p = plan();
    var ps = posts().filter(function (x) { return x.status === "approved"; });
    var statics = ps.filter(function (x) { return x.format !== "reel"; });
    var reels = ps.filter(function (x) { return x.format === "reel"; });
    if (!statics.length) { toast(reels.length ? "Only reels are approved. They're in Reel Studio." : "No approved posts to export yet."); return; }
    var header = ["Date", "Time", "Caption", "Media filenames", "First comment", "Format", "Pillar", "Title", "Auto-post"];
    var rows = [header.join(",")];
    statics.forEach(function (x) { rows.push([x.date, x.time || "", fullCaption(x), mediaNames(x).join(";"), x.firstComment || "", FORMAT[x.format], x.pillar, x.title, "off"].map(csvCell).join(",")); });
    var csv = "﻿" + rows.join("\r\n") + "\r\n";
    var base = slug(c.name) + "_" + p.month + "_" + (c.scheduler || "scheduler");
    if (csvOnly) { await saveFile(base + ".csv", new Blob([csv], { type: "text/csv" })); return; }
    if (!window.JSZip) { toast("The ZIP library didn't load. Check your connection and reload."); return; }
    toast("Rendering " + statics.reduce(function (a, x) { return a + x.slides.length; }, 0) + " images…");
    var zip = new JSZip();
    zip.file(base + ".csv", csv);
    var media = zip.folder("media"), caps2 = zip.folder("captions");
    for (var k = 0; k < statics.length; k++) {
      var x = statics[k], names = mediaNames(x);
      for (var i = 0; i < x.slides.length; i++) media.file(names[i], await slidePng(x, i, c));
      caps2.file(x.date + "_" + slug(x.title) + ".txt", captionTxt(x));
    }
    zip.file("README.txt", "Export from Monthly Social Plan (" + (S.settings.agencyName || "Finomes") + ")\nClient: " + c.name + " " + c.handle + "\nMonth: " + monthLabel(p.month) + "\nScheduler: " + (SCHEDULERS[c.scheduler] || "") + "\n\n" + statics.length + " approved posts. Auto-post is OFF: confirm each post in the scheduler.\nUpload the files in media/ first, then match them using the Media filenames column (carousel files are separated by ';').\nStories need their stickers added in the Instagram app.\n" + (reels.length ? "\n" + reels.length + " approved reel(s) are not in this export. Edit them in Reel Studio:\n" + reels.map(function (r) { return "- " + r.date + " " + r.title; }).join("\n") + "\n" : ""));
    var blob = await zip.generateAsync({ type: "blob" });
    var ok = await saveFile(base + ".zip", blob);
    if (ok && !S.readOnly) {
      var go = await confirmBox("Mark them as scheduled?", "Once you've uploaded the " + statics.length + " posts to " + (SCHEDULERS[c.scheduler] || "the scheduler") + ", mark them as scheduled so the plan shows what's done.", "Mark " + statics.length + " as scheduled");
      if (go) { for (var j = 0; j < statics.length; j++) await setStatus(statics[j], "scheduled"); toast(statics.length + " posts marked as scheduled"); }
    }
  }

  // ================================================================ drag & drop (mouse + touch)
  var drag = null, suppressClick = false;
  document.addEventListener("pointerdown", function (e) {
    if (S.readOnly || e.button > 0) return;
    var src = e.target.closest("[data-drag]");
    if (!src || !root.contains(src)) return;
    if (e.target.closest(".x")) return;
    drag = { src: src, kind: src.dataset.drag, x: e.clientX, y: e.clientY, id: e.pointerId, touch: e.pointerType !== "mouse", active: false, ghost: null, over: null };
    if (drag.touch) drag.timer = setTimeout(function () { if (drag && !drag.active) startDrag(e.clientX, e.clientY); }, 380);
  });
  document.addEventListener("pointermove", function (e) {
    if (!drag || e.pointerId !== drag.id) return;
    var dx = e.clientX - drag.x, dy = e.clientY - drag.y, dist = Math.hypot(dx, dy);
    if (!drag.active) {
      if (drag.touch) { if (dist > 10) { clearTimeout(drag.timer); drag = null; } return; }
      if (dist < 6) return;
      startDrag(e.clientX, e.clientY);
    }
    moveDrag(e.clientX, e.clientY);
  });
  document.addEventListener("touchmove", function (e) { if (drag && drag.active) e.preventDefault(); }, { passive: false });
  function endDrag(e, cancel) {
    if (!drag || (e && e.pointerId !== drag.id)) return;
    clearTimeout(drag.timer);
    var d = drag; drag = null;
    if (!d.active) return;
    suppressClick = true; setTimeout(function () { suppressClick = false; }, 60);
    if (d.ghost) d.ghost.remove();
    d.src.classList.remove("dragging-src");
    document.body.classList.remove("is-dragging");
    if (d.over) d.over.classList.remove("drop-hover");
    if (!cancel && d.over) handleDrop(d.kind, d.src, d.over);
  }
  document.addEventListener("pointerup", function (e) { endDrag(e, false); });
  document.addEventListener("pointercancel", function (e) { endDrag(e, true); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && drag && drag.active) endDrag(null, true); });
  function startDrag(x, y) {
    drag.active = true;
    var r = drag.src.getBoundingClientRect();
    var g = drag.src.cloneNode(true);
    g.classList.add("drag-ghost");
    g.style.width = r.width + "px"; g.style.height = r.height + "px";
    drag.offX = drag.x - r.left; drag.offY = drag.y - r.top;
    document.body.appendChild(g);
    drag.ghost = g;
    drag.src.classList.add("dragging-src");
    document.body.classList.add("is-dragging");
    if (navigator.vibrate) try { navigator.vibrate(12); } catch (err) { /* ignore */ }
    moveDrag(x, y);
  }
  function moveDrag(x, y) {
    drag.ghost.style.left = x - drag.offX + "px";
    drag.ghost.style.top = y - drag.offY + "px";
    drag.ghost.style.display = "none";
    var el = document.elementFromPoint(x, y);
    drag.ghost.style.display = "";
    var want = drag.kind === "post" ? "day" : drag.kind === "tile" ? "tile" : "slide";
    var over = el && el.closest('[data-drop="' + want + '"]');
    if (over === drag.src) over = null;
    if (over !== drag.over) {
      if (drag.over) drag.over.classList.remove("drop-hover");
      if (over) over.classList.add("drop-hover");
      drag.over = over;
    }
  }
  function handleDrop(kind, src, over) {
    if (kind === "post") {
      var p = posts().find(function (x) { return x.id === src.dataset.post; });
      if (p) movePost(p, over.dataset.date);
    } else if (kind === "tile") {
      var a = posts().find(function (x) { return x.id === src.dataset.post; });
      var b = posts().find(function (x) { return x.id === over.dataset.target; });
      if (!a || !b || a.id === b.id) return;
      var ad = a.date, bd = b.date, at = a.time, bt = b.time;
      var a2 = clone(a), b2 = clone(b);
      a2.movedFrom = a.movedFrom === bd ? null : (a.movedFrom || ad); a2.date = bd; a2.time = bt;
      b2.movedFrom = b.movedFrom === ad ? null : (b.movedFrom || bd); b2.date = ad; b2.time = at;
      commitPost(a2); commitPost(b2, "Swapped " + fmtShort(ad) + " and " + fmtShort(bd));
    } else if (kind === "slide") {
      var x = selected(); if (!x) return;
      var from = Number(src.dataset.index), to = Number(over.dataset.target);
      if (from === to) return;
      var nx = clone(x);
      var moved = nx.slides.splice(from, 1)[0];
      nx.slides.splice(to, 0, moved);
      renumber(nx);
      commitPost(nx, "Slide moved to position " + (to + 1));
    }
  }
  function renumber(x) {
    var n = x.slides.length;
    x.slides.forEach(function (s, i) {
      s.order = i + 1;
      if (x.format === "carousel") s.layout = i === 0 ? "cover" : i === n - 1 ? "cta" : "content";
    });
  }

  // ================================================================ events
  function scrollToId(id) { var el = document.getElementById(id); if (el) el.scrollIntoView({ behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth", block: "start" }); }
  function selectPost(id, scroll) {
    S.selectedId = id; S.editCaption = false; S.requestOpen = false; S.drafts = {};
    if (S.route !== "plan") { location.hash = S.readOnly ? "client-view-" + S.clientId : "plan"; }
    render();
    if (scroll) setTimeout(function () { scrollToId("posts"); }, 60);
  }

  var actions = {
    closeModal: closeModal,
    toggleTheme: function () {
      S.theme = isDark() ? "light" : "dark";
      lsSet("msp:theme", S.theme);
      applyTheme(); render();
    },
    clientMenu: clientMenu,
    accountMenu: accountMenu,
    switchClient: function (el) { closeModal(); switchClient(el.dataset.id); },
    newClient: function () { if (!S.canAdmin) return toast("Only editors of this page can add clients."); newClientModal(); },
    select: function (el) { selectPost(el.dataset.id, el.dataset.scroll === "1" || window.innerWidth < 1100 && el.classList.contains("prow")); },
    openPost: function (el) { var p = findPost(el.dataset.id); if (!p) return; S.month = p._month; selectPost(p.id, true); },
    openMonth: function (el) { if (el.dataset.month) { setMonth(el.dataset.month); selectPost(el.dataset.id, true); } },
    realInfo: function (el) {
      var c = client(); var r = (c.recentPosts || []).find(function (x) { return "rp-" + x.id === el.dataset.id; }); if (!r) return;
      openModal('<div class="modal"><div class="label">Posted ' + fmtDay(r.date) + (r.time ? " · " + fmtTime(r.time) : "") + " · " + FORMAT[r.format] + "</div><h2>" + esc(r.title) + "</h2>" + (r.hook ? '<p style="margin:0">' + esc(r.hook) + "</p>" : "") + '<div class="grid3 num">' + [["Reach", r.reach], ["Saves", r.saves], ["Shares", r.shares], ["Comments", r.comments], ["Likes", r.likes]].map(function (m) { return '<div><div class="label">' + m[0] + '</div><div style="font-family:var(--serif);font-size:26px">' + fmtInt(m[1]) + "</div></div>"; }).join("") + '</div><p class="muted" style="margin:0;font-size:12px">Source: ' + esc(c.dataSource || "not recorded") + '</p><div class="foot"><button class="btn primary" data-act="closeModal">Close</button></div></div>');
    },
    prevPost: function () { var ps = posts(), i = ps.findIndex(function (p) { return p.id === S.selectedId; }); if (i > 0) selectPost(ps[i - 1].id); },
    nextPost: function () { var ps = posts(), i = ps.findIndex(function (p) { return p.id === S.selectedId; }); if (i < ps.length - 1) selectPost(ps[i + 1].id); },
    igTab: function (el) { S.igTab = el.dataset.tab; render(); },
    addPost: function () { if (!plan()) return; addPostModal(); },
    deletePost: async function () {
      var x = selected(); if (!x) return;
      if (!(await confirmBox("Delete this post?", "“" + x.title + "” on " + fmtDay(x.date) + " will be removed from the plan. This can't be undone.", "Delete post", true))) return;
      var ps = posts(), i = ps.indexOf(x);
      var p = plan();
      S.posts[p.id] = (S.posts[p.id] || []).filter(function (q) { return q.id !== x.id; });
      S.selectedId = (ps[i + 1] || ps[i - 1] || {}).id || null;
      render();
      Store.deletePost(p.id, x.id).then(function () { toast("Post deleted"); }, writeFailed);
    },
    putBack: function () { var x = selected(); if (x && x.movedFrom) { var d = x.movedFrom; var nx = clone(x); nx.date = d; nx.movedFrom = null; commitPost(nx, "Put back on " + fmtDay(d)); } },
    moveToDay: function () { var x = selected(); var v = document.getElementById("move-day").value; if (x) movePost(x, v); },
    approve: function () { var x = selected(); if (x) setStatus(x, "approved", x.format === "reel" ? "Shot list approved" : "Approved"); },
    unapprove: function () { var x = selected(); if (x) setStatus(x, "awaiting", "Approval undone"); },
    sendForApproval: function () { var x = selected(); if (x) setStatus(x, "awaiting", "Sent for approval"); },
    markScheduled: function () { var x = selected(); if (x) setStatus(x, "scheduled", "Marked as scheduled"); },
    markPosted: function () { var x = selected(); if (x) setStatus(x, "posted", "Marked as posted"); },
    backToApproved: function () { var x = selected(); if (x) setStatus(x, "approved", "Back to approved"); },
    openRequest: function () { S.requestOpen = true; render(); setTimeout(function () { var t = document.getElementById("req-note"); if (t) t.focus(); }, 40); },
    cancelRequest: function () { S.requestOpen = false; delete S.drafts.req; render(); },
    submitRequest: function () {
      var x = selected(); var note = (document.getElementById("req-note").value || "").trim();
      if (!note) { toast("Write what should change first."); return; }
      var nx = clone(x);
      nx.changeRequests = (nx.changeRequests || []).concat([{ note: note, at: new Date().toISOString(), resolved: false, by: requester() }]);
      nx.status = "changes";
      S.requestOpen = false; delete S.drafts.req;
      commitPost(nx, "Request saved. " + reviser() + " will use it for the next revision.");
    },
    resolveReq: function (el) { reqResolved(el.dataset.id, Number(el.dataset.index), true); },
    reopenReq: function (el) { reqResolved(el.dataset.id, Number(el.dataset.index), false); },
    editCaption: function () { S.editCaption = true; delete S.drafts.cap; delete S.drafts.tags; delete S.drafts.fc; render(); setTimeout(function () { var t = document.getElementById("cap-edit"); if (t) t.focus(); }, 40); },
    cancelCaption: function () { S.editCaption = false; S.drafts = {}; render(); },
    saveCaption: function () {
      var x = selected(); var nx = clone(x);
      nx.caption = document.getElementById("cap-edit").value;
      nx.hashtags = document.getElementById("tags-edit").value.split(/[\s,]+/).filter(Boolean).map(function (t) { return t[0] === "#" ? t : "#" + t; });
      nx.firstComment = document.getElementById("fc-edit").value;
      S.editCaption = false; S.drafts = {};
      commitPost(nx, nx.hashtags.length > 5 ? "Caption saved. Tip: keep it to 3–5 hashtags." : "Caption saved");
    },
    copyCaption: function () { var x = selected(); if (x) copyText(fullCaption(x), "Caption"); },
    toggleCheck: function (el) { var x = selected(); var nx = clone(x); var i = Number(el.dataset.index); nx.checklist[i].done = !nx.checklist[i].done; commitPost(nx); },
    addCheck: function () {
      openModal('<form class="modal" id="ck-form"><h2>Add a confirmation</h2><label class="field"><span>What needs confirming?</span><input type="text" id="ck-text" required autofocus placeholder="e.g. Confirm the price is ₹950"></label><div class="foot"><button type="button" class="btn" data-act="closeModal">Cancel</button><button class="btn primary" type="submit">Add</button></div></form>');
      document.getElementById("ck-form").addEventListener("submit", function (e) { e.preventDefault(); var t = document.getElementById("ck-text").value.trim(); if (!t) return; var nx = clone(selected()); nx.checklist = (nx.checklist || []).concat([{ text: t, done: false }]); closeModal(); commitPost(nx, "Added"); });
    },
    lightbox: function (el) { openLightbox(Number(el.dataset.index)); },
    lbPrev: function () { if (lb && lb.i > 0) { lb.i--; drawLightbox(); } },
    lbNext: function () { var x = selected(); if (lb && x && lb.i < x.slides.length - 1) { lb.i++; drawLightbox(); } },
    lbDownload: async function () { var x = selected(); if (!x || !lb) return; await saveFile(mediaNames(x)[lb.i], await slidePng(x, lb.i, client())); },
    removeSlide: async function (el) {
      var x = selected(); var i = Number(el.dataset.index);
      if (!(await confirmBox("Remove slide " + (i + 1) + "?", "The slide's text and photo will be removed from this post.", "Remove slide", true))) return;
      var nx = clone(x); nx.slides.splice(i, 1); renumber(nx); commitPost(nx, "Slide removed");
    },
    addSlide: function () { var x = selected(); var nx = clone(x); var n = nx.slides.length; nx.slides.splice(Math.max(1, n - 1), 0, { order: n, image: "", text: "New slide\nWrite this slide's point here.", layout: "content" }); renumber(nx); commitPost(nx, "Slide added").then(function () { openEditor(Math.max(1, n - 1)); }); },
    openEditor: function () { openEditor(0); },
    edPick: function (el) { ed.i = Number(el.dataset.index); drawEditor(); },
    edAdd: function () { var n = ed.post.slides.length; ed.post.slides.splice(Math.max(1, n - 1), 0, { order: n, image: "", text: "New slide\nWrite this slide's point here.", layout: "content" }); renumber(ed.post); ed.i = Math.max(1, n - 1); drawEditor(); },
    edDelete: function () { ed.post.slides.splice(ed.i, 1); renumber(ed.post); ed.i = Math.max(0, ed.i - 1); drawEditor(); },
    edRemoveImg: function () { ed.post.slides[ed.i].image = ""; drawEditor(); },
    edDownload: async function () { await saveFile(mediaNames(ed.post)[ed.i], await slidePng(ed.post, ed.i, client())); },
    edSave: function () { var p = ed.post; closeModal(); commitPost(p, "Design saved"); },
    downloadPost: function () { downloadPost().catch(function (e) { console.warn(e); toast("Couldn't build the download."); }); },
    exportApproved: function () { exportApproved(false).catch(function (e) { console.warn(e); toast("Export failed. Try again."); }); },
    addShot: function () { var nx = clone(selected()); nx.shotList = (nx.shotList || []).concat([{ clip: (nx.shotList || []).length + 1, seconds: 3, shot: "New shot", onScreenText: "", broll: "" }]); commitPost(nx); },
    removeShot: function (el) { var nx = clone(selected()); nx.shotList.splice(Number(el.dataset.index), 1); nx.shotList.forEach(function (s, i) { s.clip = i + 1; }); commitPost(nx, "Clip removed"); },
    toReelStudio: function (el, e) { e.preventDefault(); S.reelScope = "month"; location.hash = "reels"; setTimeout(function () { var t = document.getElementById("reelnote-" + el.dataset.id); if (t) t.closest(".reel").scrollIntoView({ block: "center" }); }, 120); },
    reelStatus: function (el) { var x = findPost(el.dataset.id); if (!x) return; var nx = clone(x); nx.reelStatus = el.dataset.state; commitPost(nx, "Reel marked “" + el.dataset.state + "”"); },
    reelScope: function (el) { S.reelScope = el.dataset.scope; render(); },
    removeClip: async function (el) {
      var x = findPost(el.dataset.id); var i = Number(el.dataset.index); var clip = x.clips[i];
      if (!(await confirmBox("Remove this clip?", clip.name + " will be removed from the reel.", "Remove clip", true))) return;
      var nx = clone(x); nx.clips.splice(i, 1);
      commitPost(nx, "Clip removed");
      if (caps.assets && clip.assetId && !/^data:/.test(clip.assetId)) caps.assets.delete(clip.assetId).catch(function () { /* keep the file if the delete is refused */ });
    },
    inboxFilter: function (el) { S.inboxFilter = el.dataset.filter; render(); },
    toggleTodo: function (el) {
      var p = plan(); var np = clone(p); var t = (np.todos || []).find(function (x) { return x.id === el.dataset.id; }); if (!t) return;
      t.done = !t.done;
      var i = S.plans.indexOf(p); S.plans[i] = np; render();
      Store.savePlan(np).catch(writeFailed);
    },
    todoGo: function (el) {
      if (el.dataset.go === "requests") { location.hash = "requests"; return; }
      var first = posts().find(function (x) { return x.status === "awaiting"; });
      if (first) selectPost(first.id, true);
    },
    copyCmd: function (el) { copyText(el.dataset.cmd, "Command"); },
    copyClientLink: function () {
      var c = client();
      if (WP) { copyText(WP.config.appUrl, "Login address"); return; }
      if (!S.settings.artifactUrl) { toast("Paste this page's claude.ai link in Settings → Client view first."); location.hash = "setup"; return; }
      copyText(clientLink(c), "Client view link");
    },
    openClientView: function () { location.hash = "client-view-" + S.clientId; },
    exitClientView: function () { location.hash = "plan"; },
    loadDemo: async function () {
      if (S.clients.some(function (c) { return c.id === "diya-dusk"; }) && !(await confirmBox("Reload the sample client?", "This resets the sample clients (Diya & Dusk, Pao Republic) to their original data. Your other clients aren't touched.", "Reload sample"))) return;
      try {
        var seed = await (await fetch((WP ? WP.config.assetBase : "") + "seed.json")).json();
        if (S.mode === "db") {
          // keep current settings and other clients: only write the sample docs
          seed.settings = Object.assign({}, seed.settings, S.settings);
        }
        toast("Loading the sample client…");
        await Store.importBundle(seed, null);
        switchClient("diya-dusk");
        toast("Sample client loaded");
      } catch (e) { writeFailed(e); }
    },
    backup: async function () {
      try { var b = await Store.exportBundle(); await saveFile("social-plan-backup_" + today() + ".json", new Blob([JSON.stringify(b, null, 2)], { type: "application/json" })); }
      catch (e) { console.warn(e); toast("Couldn't build the backup."); }
    },
    deleteClient: async function (el) {
      var c = S.clients.find(function (x) { return x.id === el.dataset.id; }); if (!c) return;
      if (!(await confirmBox("Delete " + c.name + "?", "The client and its brand kit are removed. Its saved plans stay in storage and come back if you add a client with the same name.", "Delete client", true))) return;
      try {
        await Store.deleteClient(c.id);
        if (c.id === S.clientId) { var other = S.clients.find(function (x) { return x.id !== c.id; }); if (other) switchClient(other.id); }
        toast(c.name + " deleted");
      } catch (e) { writeFailed(e); }
    },
    removeLogo: function () { updateClient(function (c) { c.brandKit.logo = ""; }, "Logo removed"); },
    addPillar: function () { updateClient(function (c) { c.pillars.push({ name: "New pillar", targetPercent: 0, color: "#8C6BB1" }); }); },
    removePillar: async function (el) {
      var c = client(); var i = Number(el.dataset.index); var name = c.pillars[i].name;
      var n = allClientPosts().filter(function (x) { return x.pillar === name; }).length;
      if (n && !(await confirmBox("Remove “" + name + "”?", n + " planned post(s) use this pillar. They keep the label, but it won't count in the pillar mix.", "Remove pillar", true))) return;
      updateClient(function (c2) { c2.pillars.splice(i, 1); }, "Pillar removed");
    },
    setScheduler: function (el) { updateClient(function (c) { c.scheduler = el.dataset.val; }, "Scheduler set to " + SCHEDULERS[el.dataset.val]); },
  };

  function requester() {
    if (S.readOnly) return "Client" + (S.user.name ? " (" + S.user.name + ")" : "");
    return (S.settings.agencyName || "Agency") + (S.user.name ? " (" + S.user.name + ")" : "");
  }
  function reqResolved(id, i, val) {
    var x = findPost(id); if (!x) return;
    var nx = clone(x);
    nx.changeRequests[i].resolved = val;
    nx.changeRequests[i].resolvedAt = val ? new Date().toISOString() : null;
    if (!val && nx.status !== "changes") nx.status = "changes";
    if (val && nx.status === "changes" && !nx.changeRequests.some(function (r) { return !r.resolved; })) nx.status = "awaiting";
    commitPost(nx, val ? "Marked resolved. The post is back in review." : "Request reopened");
  }

  function updateClient(fn, msg) {
    if (!S.canAdmin) { toast("Only editors of this page can change settings."); render(); return; }
    var c = clone(client()); fn(c);
    var i = S.clients.findIndex(function (x) { return x.id === c.id; }); S.clients[i] = c;
    ensureBrandFonts(c);
    render();
    Store.saveClient(c).then(function () { if (msg) toast(msg); }, writeFailed);
  }
  function setPath(obj, path, val) { var ks = path.split("."); var o = obj; for (var i = 0; i < ks.length - 1; i++) o = o[ks[i]] = o[ks[i]] || {}; o[ks[ks.length - 1]] = val; }
  function coerce(el) {
    var t = el.dataset.type, v = el.type === "checkbox" ? el.checked : el.value;
    if (t === "bool") return !!v;
    if (t === "int") return Math.max(1, parseInt(v, 10) || 1);
    if (t === "intnull") return v === "" ? null : Math.max(0, parseInt(v, 10) || 0);
    if (t === "list") return v.split("\n").map(function (s) { return s.trim(); }).filter(Boolean);
    if (t === "csv") return v.split(",").map(function (s) { return s.trim(); }).filter(Boolean);
    return v;
  }

  document.addEventListener("click", function (e) {
    if (suppressClick) { e.preventDefault(); e.stopPropagation(); return; }
    var el = e.target.closest("[data-act]");
    if (!el) return;
    if (el.tagName === "INPUT" && el.type === "checkbox") { /* handled on change */ }
    var fn = actions[el.dataset.act];
    if (!fn) return;
    if (el.tagName === "A") e.preventDefault();
    if (el.tagName !== "INPUT") e.preventDefault();
    fn(el, e);
  }, true);

  document.addEventListener("input", function (e) {
    var t = e.target;
    if (t.id === "req-note") S.drafts.req = t.value;
    else if (t.id === "cap-edit") S.drafts.cap = t.value;
    else if (t.id === "tags-edit") S.drafts.tags = t.value;
    else if (t.id === "fc-edit") S.drafts.fc = t.value;
  });

  document.addEventListener("change", function (e) {
    var t = e.target;
    if (t.dataset.change === "month") {
      if (t.value === "__new") { startNewMonth(); return; }
      setMonth(t.value);
      return;
    }
    if (t.dataset.upload) { handleUpload(t); return; }
    if (t.dataset.set) { var v = coerce(t); var path = t.dataset.set; updateClient(function (c) { setPath(c, path, v); }, "Saved"); return; }
    if (t.dataset.setting) { if (!S.canAdmin) return toast("Only editors of this page can change settings."); var s = clone(S.settings); s[t.dataset.setting] = t.value.trim(); S.settings = s; render(); Store.saveSettings(s).then(function () { toast("Saved"); }, writeFailed); return; }
    if (t.dataset.pillar != null) {
      var i = Number(t.dataset.pillar), f = t.dataset.field, val = f === "targetPercent" ? Math.max(0, Math.min(100, Number(t.value) || 0)) : t.value;
      var oldName = client().pillars[i].name;
      updateClient(function (c) { c.pillars[i][f] = val; }, "Saved");
      if (f === "name" && oldName !== val) renamePillarInPosts(oldName, val);
      return;
    }
    if (t.dataset.shot != null) {
      var x = selected(); var nx = clone(x); var si = Number(t.dataset.shot);
      nx.shotList[si][t.dataset.field] = t.dataset.field === "seconds" ? Math.max(0.5, Number(t.value) || 1) : t.value;
      commitPost(nx); return;
    }
    if (t.dataset.postfield) { var nx2 = clone(selected()); nx2[t.dataset.postfield] = t.value; commitPost(nx2, "Saved"); return; }
    if (t.dataset.reelnote) { var rx = findPost(t.dataset.reelnote); if (!rx) return; var nr = clone(rx); nr.reelNotes = t.value; commitPost(nr, "Notes saved"); return; }
  });

  document.addEventListener("toggle", function (e) { if (e.target.id === "how") lsSet("msp:how", e.target.open); }, true);

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && modalEl) { closeModal(); return; }
    if (lb && modalEl) { if (e.key === "ArrowLeft") actions.lbPrev(); if (e.key === "ArrowRight") actions.lbNext(); return; }
    var tag = (e.target.tagName || "").toLowerCase();
    if (modalEl || tag === "input" || tag === "textarea" || tag === "select" || e.metaKey || e.ctrlKey || e.altKey) return;
    if (S.route !== "plan") return;
    if (e.key === "j" || e.key === "ArrowDown" && e.target.closest && e.target.closest(".plist")) { actions.nextPost(); e.preventDefault(); }
    if (e.key === "k" || e.key === "ArrowUp" && e.target.closest && e.target.closest(".plist")) { actions.prevPost(); e.preventDefault(); }
  });

  async function renamePillarInPosts(oldName, newName) {
    var list = allClientPosts().filter(function (x) { return x.pillar === oldName; });
    for (var i = 0; i < list.length; i++) { var nx = clone(list[i]); nx.pillar = newName; await commitPost(nx); }
    if (list.length) toast(list.length + " post(s) moved to “" + newName + "”");
  }

  async function handleUpload(input) {
    var files = Array.prototype.slice.call(input.files || []);
    input.value = "";
    if (!files.length) return;
    var kind = input.dataset.upload;
    if (kind === "backup") {
      try {
        var b = JSON.parse(await files[0].text());
        if (!b || !Array.isArray(b.clients) || !Array.isArray(b.plans)) throw new Error("bad");
        if (!(await confirmBox("Restore this backup?", "It has " + b.clients.length + " client(s) and " + b.plans.length + " plan(s). Matching clients and plans are replaced.", "Restore"))) return;
        toast("Restoring…");
        await Store.importBundle(b);
        toast("Backup restored");
      } catch (e) { toast("That file isn't a Monthly Social Plan backup."); }
      return;
    }
    var stored = [];
    for (var i = 0; i < files.length; i++) {
      var f = files[i];
      try { stored.push({ ref: await storeFile(f, kind), name: f.name, type: f.type }); }
      catch (e) { toast(e.message || "Upload failed for " + f.name); }
    }
    if (!stored.length) return;
    if (kind === "logo") updateClient(function (c) { c.brandKit.logo = stored[0].ref; }, "Logo updated");
    else if (kind === "slide" && ed) { ed.post.slides[ed.i].image = stored[0].ref; drawEditor(); toast("Photo added. Save the design to keep it."); }
    else if (kind === "clip") {
      var x = findPost(input.dataset.id); if (!x) return;
      var nx = clone(x); nx.clips = (nx.clips || []).concat(stored.map(function (s) { return { assetId: s.ref, name: s.name, type: s.type, at: new Date().toISOString() }; }));
      if (nx.reelStatus === "to film") nx.reelStatus = "filmed";
      commitPost(nx, stored.length + " clip(s) uploaded");
    }
  }
  async function storeFile(f, kind) {
    var isVideo = /^video\//.test(f.type);
    if (caps.assets) {
      var maxMb = WP ? (WP.config.maxUploadMb || 50) : 20;
      if (f.size > maxMb * 1024 * 1024) throw new Error(f.name + " is over " + maxMb + " MB. Trim or compress it first.");
      toast("Uploading " + f.name + "…");
      var res = await caps.assets.upload(f);
      return res.id;
    }
    if (S.mode === "db") throw new Error("Uploading needs edit access to this page.");
    // local mode: keep small images inline
    if (isVideo) throw new Error("Video clips can only be uploaded on the published page.");
    if (f.size > 1.5 * 1024 * 1024) throw new Error(f.name + " is too big for local mode (1.5 MB max).");
    return await new Promise(function (res, rej) { var r = new FileReader(); r.onload = function () { res(r.result); }; r.onerror = rej; r.readAsDataURL(f); });
  }

  // ================================================================ client & month switching
  var subs = { plans: null, posts: {} }, pendingMonth = {};
  function switchClient(id) {
    if (!S.clients.some(function (c) { return c.id === id; }) && S.clients.length) id = S.clients[0].id;
    if (S.clientId === id && subs.plans) { render(); return; }
    S.clientId = id; S.selectedId = null; S.plans = []; S.posts = {}; S.month = null; S.editCaption = false; S.requestOpen = false;
    lsSet("msp:client", id);
    if (subs.plans) subs.plans();
    Object.keys(subs.posts).forEach(function (k) { subs.posts[k](); });
    subs.posts = {};
    if (!id) { render(); return; }
    ensureBrandFonts(client());
    subs.plans = Store.watchPlans(id, function (plans) {
      S.plans = plans;
      // subscribe to posts of each plan (once)
      var ids = plans.map(function (p) { return p.id; });
      Object.keys(subs.posts).forEach(function (k) { if (ids.indexOf(k) < 0) { subs.posts[k](); delete subs.posts[k]; delete S.posts[k]; } });
      ids.forEach(function (pid) {
        if (subs.posts[pid]) return;
        subs.posts[pid] = Store.watchPosts(pid, function (list) { S.posts[pid] = list; render(); });
      });
      if (!S.month || !plans.some(function (p) { return p.month === S.month; })) S.month = pickMonth(plans);
      render();
    });
    render();
  }
  function pickMonth(plans) {
    if (!plans.length) return null;
    var want = pendingMonth[S.clientId] || lsGet("msp:month:" + S.clientId, null);
    if (want && plans.some(function (p) { return p.month === want; })) { delete pendingMonth[S.clientId]; return want; }
    var next = addMonths(today().slice(0, 7), 1);
    if (plans.some(function (p) { return p.month === next; })) return next;
    var cur = today().slice(0, 7);
    if (plans.some(function (p) { return p.month === cur; })) return cur;
    return plans.map(function (p) { return p.month; }).sort().reverse()[0];
  }
  function setMonth(m) {
    S.month = m; S.selectedId = null; S.editCaption = false; S.requestOpen = false; S.drafts = {};
    lsSet("msp:month:" + S.clientId, m);
    render();
  }
  async function startNewMonth() {
    if (S.readOnly) return;
    var months = S.plans.map(function (p) { return p.month; }).sort();
    var next = months.length ? addMonths(months[months.length - 1], 1) : addMonths(today().slice(0, 7), 1);
    var np = { id: S.clientId + "--" + next, clientId: S.clientId, month: next, summary: "", keyDates: [], todos: [], report: null, createdAt: new Date().toISOString() };
    pendingMonth[S.clientId] = next;
    try { await Store.savePlan(np); S.month = next; lsSet("msp:month:" + S.clientId, next); toast(monthLabel(next) + " started. Ask Claude: /plan-month " + monthLabel(next)); render(); }
    catch (e) { writeFailed(e); render(); }
  }

  // ================================================================ routing & theme
  function isDark() { return S.theme ? S.theme === "dark" : matchMedia("(prefers-color-scheme: dark)").matches; }
  function applyTheme() { if (S.theme) document.documentElement.setAttribute("data-theme", S.theme); else document.documentElement.removeAttribute("data-theme"); }
  function readRoute() {
    var h = (location.hash || "").replace(/^#/, "");
    var m = h.match(/^client-view-([a-z0-9-]+)$/);
    if (m) {
      S.readOnly = true; S.route = "plan";
      if (S.clients.length && S.clientId !== m[1]) switchClient(m[1]);
      else if (!S.clients.length) S.wantClient = m[1];
    } else {
      S.readOnly = !S.canAdmin && S.mode === "db";
      S.route = ["plan", "grid", "calendar", "reels", "requests", "setup"].indexOf(h) >= 0 ? h : "plan";
      if (S.readOnly && ["reels", "requests", "setup"].indexOf(S.route) >= 0) S.route = "plan";
    }
    closeModal();
    render();
    window.scrollTo(0, 0);
  }
  window.addEventListener("hashchange", readRoute);
  matchMedia("(prefers-color-scheme: dark)").addEventListener("change", function () { if (!S.theme) render(); });

  // ================================================================ boot
  async function boot() {
    applyTheme();
    if (WP) { document.documentElement.classList.add("wp-mode"); WP.onActivity(function () { render(); }); }
    firstTimer = setTimeout(function () { S.connectNote = "Saved data can't be reached yet. Showing what's loaded so far."; render(); }, 10000);
    await Store.init();
    if (S.mode === "local") { clearTimeout(firstTimer); firstTimer = null; }
    if (caps.user) {
      try {
        var me = await caps.user.me();
        S.user.name = (me && me.name) || "";
        S.user.initials = S.user.name ? initials(S.user.name) : "";
        var canEdit = await caps.user.canEdit();
        S.canAdmin = canEdit !== false;
      } catch (e) { /* identity is optional */ }
    }
    Store.watchSettings(function (s) { S.settings = s; if (!S.user.initials && s.userName) S.user.initials = initials(s.userName); render(); });
    var firstClients = true;
    Store.watchClients(function (list) {
      S.clients = list.sort(function (a, b) { return a.name.localeCompare(b.name); });
      S.ready = true;
      if (firstClients || !S.clients.some(function (c) { return c.id === S.clientId; })) {
        firstClients = false;
        var h = (location.hash || "").match(/^#client-view-([a-z0-9-]+)$/);
        var want = (h && h[1]) || S.wantClient || lsGet("msp:client", null) || S.settings.defaultClientId || (S.clients[0] && S.clients[0].id);
        if (S.clients.length) switchClient(want); else { S.clientId = null; }
      } else {
        ensureBrandFonts(client());
      }
      render();
    });
    readRoute();
  }
  boot();
})();
