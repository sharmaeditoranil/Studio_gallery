// Films on a gallery: the shelf and the player (studio and client page), adding a film, and the studio's own bunny.net.
SG.film = (() => {
  const { esc, icon, api, toast, modal } = SG, KINDS = ['Full wedding film', 'Highlight', 'Teaser', 'Reel', 'WhatsApp status', 'Pre-wedding', 'Other video'], TALL = ['Reel', 'WhatsApp status'];
  const len = (s) => { s = Math.round(s); const h = Math.floor(s / 3600), m = Math.floor(s / 60) % 60, x = String(s % 60).padStart(2, '0'); return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}`; };
  const isTall = (f) => f.tall || TALL.includes(f.kind);
  const order = (a, b) => KINDS.indexOf(a.kind) - KINDS.indexOf(b.kind) || a.id - b.id;

  /** Cards for all films. pic(film) gives a picture; more(film) gives extra buttons for the studio. */
  function shelf(films, { pic, more = () => '', dl } = {}) {
    const card = (f) => `<article class="film ${isTall(f) ? 'tall' : ''} ${f.state}"><button type="button" class="fpic" data-film="${f.id}" ${f.state === 'ready' ? '' : 'disabled'} aria-label="Play ${esc(f.title)}">${pic?.(f) ? `<img loading="lazy" src="${esc(pic(f))}" alt="" onerror="this.remove()">` : ''}${f.state === 'ready' ? `<span class="fplay">${icon('play')}</span>` : `<span class="fst">${{ uploading: 'Uploading…', work: 'Being prepared…', bad: 'Not saved. Delete it and add it again.' }[f.state]}</span>`}${f.secs ? `<i>${len(f.secs)}</i>` : ''}</button><div class="ftx"><div><b>${esc(f.title)}</b>${f.title !== f.kind ? `<small>${esc(f.kind)}</small>` : ''}</div>${dl?.(f) ? `<a class="btn rnd sm" href="${esc(dl(f))}" aria-label="Download ${esc(f.title)}" title="Download">${icon('down')}</a>` : ''}${more(f)}</div></article>`;
    const l = [...films].sort(order), wide = l.filter((f) => !isTall(f)), tall = l.filter(isTall);
    return (wide.length ? `<div class="films">${wide.map(card).join('')}</div>` : '') + (tall.length ? `<div class="films tl">${tall.map(card).join('')}</div>` : '');
  }
  const bindShelf = (films, src, root = document) => { const l = [...films].sort(order).filter((f) => f.state === 'ready'); root.querySelectorAll('[data-film]').forEach((b) => (b.onclick = () => play(l, l.findIndex((f) => f.id === +b.dataset.film), src))); };

  /** Full screen player. Long films come from bunny.net with their own controls, short ones play here. */
  function play(list, i, src) {
    const p = document.createElement('div'); p.className = 'cine'; p.setAttribute('role', 'dialog'); p.setAttribute('aria-modal', 'true'); document.body.appendChild(p); document.documentElement.style.overflow = 'hidden';
    const back = document.activeElement, end = () => { p.remove(); document.documentElement.style.overflow = ''; document.removeEventListener('keydown', key); removeEventListener('popstate', end); back?.focus?.(); }, close = () => history.back();   // the back key of the phone closes the player too
    history.pushState({ film: 1 }, ''); addEventListener('popstate', end);
    const draw = () => {
      const f = list[i]; p.setAttribute('aria-label', f.title);
      p.innerHTML = `<div class="ctop"><div><b>${esc(f.title)}</b>${f.title !== f.kind ? `<small>${esc(f.kind)}</small>` : ''}</div><button type="button" class="cx" data-a="x" aria-label="Close">${icon('close')}</button></div><div class="cbox ${isTall(f) ? 'tall' : ''}">${f.embed ? `<iframe src="${esc(f.embed)}?autoplay=true&preload=true&rememberPosition=true" title="${esc(f.title)}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>` : `<video src="${esc(src(f))}" controls autoplay playsinline ${isTall(f) ? 'loop' : ''}></video>`}</div>${list.length > 1 ? `<div class="cnav"><button type="button" data-a="p" ${i ? '' : 'disabled'}>${icon('back')}Previous</button><span>${i + 1} of ${list.length}</span><button type="button" data-a="n" ${i < list.length - 1 ? '' : 'disabled'}>Next${icon('next')}</button></div>` : ''}`;
      const v = p.querySelector('video'); if (v) {
        const k = 'sg_film_' + f.id; v.addEventListener('loadedmetadata', () => { const t = +localStorage.getItem(k); if (t > 10 && t < v.duration - 15 && !v.loop) v.currentTime = t; });
        let last = 0; v.addEventListener('timeupdate', () => { if (Math.abs(v.currentTime - last) > 4) { last = v.currentTime; localStorage.setItem(k, Math.floor(last)); } }); v.addEventListener('ended', () => { localStorage.removeItem(k); if (i < list.length - 1) { i++; draw(); } });
        v.addEventListener('error', () => { p.querySelector('.cbox').innerHTML = `<div class="cerr"><b>This film is still being prepared</b><p>Please try again in a few minutes.</p><button type="button" class="btn gold" data-a="r">Try again</button></div>`; });
      }
      p.querySelector('.cx').focus();
    };
    const key = (e) => { if (e.key === 'Escape') close(); };
    p.addEventListener('click', (e) => { const a = e.target.closest('[data-a]')?.dataset.a; if (a === 'x') close(); else if (a === 'p') { i--; draw(); } else if (a === 'n') { i++; draw(); } else if (a === 'r') draw(); }); document.addEventListener('keydown', key); draw();
  }

  /** Length and shape of a video, read by the browser before anything is sent. */
  const look = (file) => new Promise((ok) => { const v = document.createElement('video'), u = URL.createObjectURL(file), end = (r) => { clearTimeout(t); URL.revokeObjectURL(u); v.removeAttribute('src'); ok(r); }, t = setTimeout(() => end({ secs: 0, tall: 0 }), 6000); v.preload = 'metadata'; v.onloadedmetadata = () => end({ secs: isFinite(v.duration) ? Math.round(v.duration) : 0, tall: v.videoHeight > v.videoWidth ? 1 : 0 }); v.onerror = () => end({ secs: 0, tall: 0 }); v.src = u; });

  /** Window "Add a film". up: { small(file, filmId), big(file, title) → row } from the upload list of app.js */
  function add(gallery, up, done, given = null) {
    modal(`<form class="wf"><h3>Add a film</h3><p class="sub">The couple watches it on the same link as the photos.</p><div class="opt four">${KINDS.map((k, i) => `<label><input type="radio" name="kind" value="${k}" ${i ? '' : 'checked'}><span>${k}</span></label>`).join('')}</div><label>Name<input name="title" maxlength="80" placeholder="Priya and Rahul, wedding film"></label>${given ? `<p class="sub">${esc(given.name)}, ${SG.bytes(given.size)}</p>` : '<label>Video<input type="file" name="file" accept="video/*,.mkv,.mts" required></label>'}<p class="sub">Up to 20 minutes and 3 GB goes to your normal storage. A longer film goes to your own bunny.net account.</p><div class="row-end"><button type="button" class="btn" data-close>Cancel</button><button class="btn pri">Upload</button></div></form>`, (d) => d.querySelector('form').addEventListener('submit', async (e) => {
      e.preventDefault(); const f = e.target, file = given || f.elements.file.files[0]; if (!file) return;
      try {
        await SG.busy(f.querySelector('.pri'), async () => {
          const m = await look(file), kind = f.elements.kind.value, r = await api('film_add', { gallery, kind, title: f.elements.title.value.trim(), size: file.size, secs: m.secs, tall: m.tall }); d.close(); done();
          if (r.tus) send(file, f.elements.title.value.trim() || kind, r, up, done); else up.small(file, r.id);
        });
      } catch (x) { if (x.code === 'BUNNY') { d.close(); connect(() => add(gallery, up, done, file)); } else toast(x.message, true); }
    }));
  }

  /** Straight from this browser to bunny.net (tus protocol): goes on after a broken connection. */
  async function send(file, title, r, up, done) {
    const row = up.big(file), b64 = (s) => btoa(String.fromCharCode(...new TextEncoder().encode(s))), base = { 'Tus-Resumable': '1.0.0', ...r.tus.headers }, wait = (ms) => new Promise((k) => setTimeout(k, ms)), type = /^video\//.test(file.type) ? file.type : 'video/mp4', PART = 32 * 1048576;
    let url = '', off = 0, bad = 0;
    try {
      while (!url || off < file.size) {
        try {
          if (!url) { const x = await fetch(r.tus.url, { method: 'POST', headers: { ...base, 'Upload-Length': String(file.size), 'Upload-Metadata': `filetype ${b64(type)},title ${b64(title)}` } }); if (x.status !== 201) throw Object.assign(new Error('bunny.net did not start the upload.'), { stop: x.status < 500 }); url = new URL(x.headers.get('Location'), r.tus.url).href; continue; }
          off = await new Promise((ok, no) => { const x = new XMLHttpRequest(), part = file.slice(off, off + PART); x.open('PATCH', url); Object.entries({ ...base, 'Upload-Offset': String(off), 'Content-Type': 'application/offset+octet-stream' }).forEach(([k, v]) => x.setRequestHeader(k, v)); x.upload.onprogress = (e) => row.at(off + e.loaded); x.onload = () => (x.status === 204 || x.status === 200 ? ok(off + part.size) : no(Object.assign(new Error('bunny.net stopped the upload.'), { stop: [401, 403, 404, 410].includes(x.status) }))); x.onerror = x.ontimeout = () => no(new Error('Network problem.')); x.send(part); });
          bad = 0; row.at(off);
        } catch (e) {
          if (e.stop || ++bad > 40) throw e; row.say(navigator.onLine ? 'Trying again…' : 'Waiting for internet'); while (!navigator.onLine) await wait(2000); await wait(Math.min(15000, bad * 1500));
          if (url) { try { const h = await fetch(url, { method: 'HEAD', headers: base }), o = h.headers.get('Upload-Offset'); if (h.ok && o !== null) off = +o; row.at(off); } catch { /* still offline: next round */ } }
        }
      }
      await api('film_sent', { id: r.id }); row.end(true); done();
    } catch (e) { row.end(false, e.message); }
  }

  async function connect(then) {
    const j = await api('biz'); if (j.bunny.on && then) return then();
    modal(`<form class="wf"><h3>${j.bunny.on ? 'bunny.net is connected' : 'Connect your bunny.net'}</h3><p class="sub">For wedding films longer than 20 minutes. The account is yours: you see the use there and you pay bunny.net directly. We add nothing.</p>${j.bunny.on ? `<p class="sub">Library ${esc(j.bunny.lib)}</p>` : `<ol class="stepl"><li>Make an account on <a href="https://bunny.net/stream/" target="_blank" rel="noopener">bunny.net</a>.</li><li>Open <b>Stream</b> and make a video library. Choose Singapore or Mumbai if it is offered.</li><li>In the library open <b>API</b>. Copy the Library ID and the API key here.</li></ol><label>Library ID<input name="lib" required inputmode="numeric" maxlength="12" autocomplete="off"></label><label>API key<input name="key" required maxlength="120" autocomplete="off" autocapitalize="none" spellcheck="false"></label>`}<div class="row-end"><button type="button" class="btn" data-close>Close</button>${j.bunny.on ? '<button class="btn danger-outline">Disconnect</button>' : '<button class="btn pri">Connect</button>'}</div></form>`, (d) => d.querySelector('form').addEventListener('submit', async (e) => {
      e.preventDefault(); if (j.bunny.on && !confirm('Disconnect bunny.net? Films already sent keep playing.')) return;
      try { const r = await SG.busy(e.submitter, () => api('bunny_save', j.bunny.on ? { off: 1 } : SG.formData(e.target))); d.close(); toast(r.message); if (!j.bunny.on) then?.(); } catch (x) { toast(x.message, true); }
    }));
  }
  return { shelf, bindShelf, play, add, connect, KINDS };
})();
