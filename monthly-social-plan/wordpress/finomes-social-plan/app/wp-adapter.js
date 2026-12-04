/* Finomes Social Plan: connects the page to WordPress.
 * Provides the same small interface the page uses on claude.ai
 * (window.claude.use("db" | "assets" | "user" | "downloads")), backed by the
 * plugin's REST API. Changes from other people arrive by polling every few
 * seconds; writes are pinned to the version last seen, so nobody silently
 * overwrites someone else's change.
 */
(function () {
  "use strict";
  var C = window.MSP_WP;
  if (!C) return;

  var cache = {};        // path -> { data, version }
  var cursor = 0, activityAfter = 0;
  var listeners = [];    // { match(path) -> bool, fire() }
  var ready = null, timer = null, polling = false, failures = 0;
  var activity = [];     // newest first
  var activityListeners = [];

  function clone(o) { return o == null ? o : JSON.parse(JSON.stringify(o)); }

  // ------------------------------------------------------------ HTTP
  function refreshNonce() {
    return fetch(C.ajax + "?action=msp_nonce", { credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j && j.success && j.data && j.data.nonce) { C.nonce = j.data.nonce; return true; } throw new Error("logged out"); });
  }
  function request(method, route, body, opts, retried) {
    opts = opts || {};
    var headers = { "X-WP-Nonce": C.nonce };
    var payload;
    if (opts.form) payload = body;
    else if (body !== undefined) { headers["Content-Type"] = "application/json"; payload = JSON.stringify(body); }
    return fetch(C.rest + route, { method: method, credentials: "same-origin", headers: headers, body: payload }).then(function (r) {
      return r.text().then(function (t) {
        var j = null;
        try { j = t ? JSON.parse(t) : null; } catch (e) { /* not JSON */ }
        if (r.ok) return j;
        var code = j && j.code;
        if (!retried && (code === "rest_cookie_invalid_nonce" || r.status === 401 || r.status === 403 && code !== "msp_forbidden")) {
          return refreshNonce().then(function () { return request(method, route, body, opts, true); }, function () { loggedOut(); throw new Error("Your session ended. Please log in again."); });
        }
        var err = new Error((j && j.message) || ("The server answered " + r.status + "."));
        err.status = r.status; err.code = code; err.data = j && j.data;
        throw err;
      });
    });
  }
  function loggedOut() {
    if (document.getElementById("msp-loggedout")) return;
    var d = document.createElement("div");
    d.id = "msp-loggedout";
    d.setAttribute("role", "alert");
    d.style.cssText = "position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:9999;background:#3B1A6B;color:#fff;padding:12px 18px;border-radius:999px;font:500 14px Inter,system-ui,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.2)";
    d.innerHTML = 'Your session ended. <a href="' + C.appUrl + '" style="color:#fff;text-decoration:underline">Log in again</a>';
    document.body.appendChild(d);
  }

  // ------------------------------------------------------------ cache & listeners
  function applyDocs(docs) {
    var changed = [];
    (docs || []).forEach(function (d) {
      var cur = cache[d.path];
      if (d.deleted) { if (cur) { delete cache[d.path]; changed.push(d.path); } return; }
      if (cur && cur.version >= d.version && cur.version !== -1) return;
      cache[d.path] = { data: d.data, version: d.version };
      changed.push(d.path);
    });
    if (changed.length) fire(changed);
  }
  function fire(paths) {
    listeners.slice().forEach(function (l) {
      if (!paths || paths.some(l.match)) l.fire();
    });
  }
  function applyActivity(list) {
    if (!list || !list.length) return;
    var known = {};
    activity.forEach(function (a) { known[a.id] = true; });
    var fresh = list.filter(function (a) { return !known[a.id]; });
    if (!fresh.length) return;
    activity = fresh.concat(activity).sort(function (a, b) { return b.id - a.id; }).slice(0, 100);
    activityAfter = Math.max(activityAfter, activity[0].id);
    activityListeners.forEach(function (f) { try { f(); } catch (e) { /* ignore */ } });
  }

  function start() {
    if (ready) return ready;
    ready = request("GET", "/bootstrap").then(function (j) {
      cursor = j.cursor || 0;
      if (j.me) C.me = j.me;
      applyDocs(j.docs);
      applyActivity(j.activity);
      schedule();
    });
    return ready;
  }
  function schedule() {
    clearTimeout(timer);
    var base = document.hidden ? 30000 : 4000;
    var wait = failures ? Math.min(60000, base * Math.pow(2, failures)) : base;
    timer = setTimeout(poll, wait);
  }
  function poll() {
    if (polling) return;
    polling = true;
    request("GET", "/changes?since=" + cursor + "&activity_after=" + activityAfter).then(function (j) {
      failures = 0;
      cursor = Math.max(cursor, j.cursor || 0);
      applyDocs(j.docs);
      applyActivity(j.activity);
    }, function () { failures++; }).then(function () { polling = false; schedule(); });
  }
  document.addEventListener("visibilitychange", function () { if (!document.hidden && ready) { clearTimeout(timer); poll(); } });

  // ------------------------------------------------------------ snapshots
  function docSnap(path) {
    var e = cache[path];
    return { id: path.split("/").pop(), exists: !!e, data: function () { return e ? clone(e.data) : undefined; } };
  }
  function inCollection(col, path) {
    return path.indexOf(col + "/") === 0 && path.slice(col.length + 1).indexOf("/") < 0;
  }
  function colSnap(col, filters) {
    var docs = Object.keys(cache).filter(function (p) { return inCollection(col, p); }).filter(function (p) {
      return filters.every(function (f) { var v = cache[p].data ? cache[p].data[f[0]] : undefined; return f[1] === "==" ? v === f[2] : f[1] === "!=" ? v !== f[2] : true; });
    }).sort().map(docSnap);
    return { docs: docs, size: docs.length, empty: !docs.length };
  }
  function listen(match, compute, cb, onErr) {
    var last = null, active = true;
    var l = {
      match: match,
      fire: function () {
        if (!active) return;
        var snap = compute();
        var sig = JSON.stringify(snap.docs ? snap.docs.map(function (d) { return [d.id, cache[pathOf(d)] && cache[pathOf(d)].version]; }) : [snap.exists, snap.exists && snap.data()]);
        if (sig === last) return;
        last = sig;
        try { cb(snap); } catch (e) { console.error(e); }
      },
    };
    function pathOf(d) { return d._path; }
    listeners.push(l);
    start().then(function () { l.fire(); }, function (e) { if (onErr) onErr(e); });
    return function () { active = false; var i = listeners.indexOf(l); if (i >= 0) listeners.splice(i, 1); };
  }

  function write(path, data) {
    var prev = cache[path];
    var body = { path: path, data: data, if_version: prev ? prev.version : 0 };
    cache[path] = { data: clone(data), version: prev ? prev.version : 0 };
    fire([path]);
    return request("PUT", "/doc", body).then(function (j) {
      cache[path] = { data: j.data != null ? j.data : clone(data), version: j.version };
      if (j.data == null) delete cache[path]; // no longer visible to this user
      fire([path]);
    }, function (err) {
      if (prev) cache[path] = prev; else delete cache[path];
      fire([path]);
      if (err.status === 409) { clearTimeout(timer); poll(); }
      throw err;
    });
  }
  function remove(path) {
    var prev = cache[path];
    if (!prev) return Promise.resolve();
    delete cache[path];
    fire([path]);
    return request("DELETE", "/doc?path=" + encodeURIComponent(path) + "&if_version=" + prev.version).then(function () { /* done */ }, function (err) {
      cache[path] = prev;
      fire([path]);
      if (err.status === 409) { clearTimeout(timer); poll(); }
      throw err;
    });
  }

  function docRef(path) {
    return {
      onSnapshot: function (cb, onErr) {
        return listen(function (p) { return p === path; }, function () { return docSnap(path); }, cb, onErr);
      },
      get: function () { return start().then(function () { return docSnap(path); }); },
      set: function (data) { return start().then(function () { return write(path, data); }); },
      delete: function () { return start().then(function () { return remove(path); }); },
    };
  }
  function colRef(col, filters) {
    filters = filters || [];
    function snap() { var s = colSnap(col, filters); s.docs.forEach(function (d, i) { d._path = col + "/" + d.id; }); return s; }
    return {
      where: function (field, op, value) { return colRef(col, filters.concat([[field, op, value]])); },
      onSnapshot: function (cb, onErr) { return listen(function (p) { return inCollection(col, p); }, snap, cb, onErr); },
      get: function () { return start().then(snap); },
    };
  }

  var db = { doc: docRef, collection: colRef };

  var assets = C.me && C.me.role === "team" ? {
    upload: function (file) {
      var fd = new FormData();
      fd.append("file", file, file.name);
      return request("POST", "/upload", fd, { form: true }).then(function (j) { return { id: j.id }; });
    },
    delete: function (id) { return request("DELETE", "/upload?id=" + encodeURIComponent(id)); },
  } : null;

  var user = {
    me: function () { return Promise.resolve({ name: C.me ? C.me.name : "" }); },
    canEdit: function () { return Promise.resolve(!!(C.me && C.me.role === "team")); },
  };

  window.claude = {
    use: function (name) {
      if (name === "db") return Promise.resolve(db);
      if (name === "assets") return Promise.resolve(assets);
      if (name === "user") return Promise.resolve(user);
      return Promise.resolve(null); // downloads: the page falls back to normal browser downloads
    },
  };

  // Extras the page uses when it runs on WordPress.
  window.MSPWP = {
    config: C,
    activity: function (clientId) { return activity.filter(function (a) { return !clientId || a.client_id === clientId; }); },
    onActivity: function (fn) { activityListeners.push(fn); },
    refresh: function () { clearTimeout(timer); poll(); },
  };
})();
