// bill.php and book.php
document.getElementById('print')?.addEventListener('click', () => print());
document.getElementById('bf')?.addEventListener('submit', async (e) => {
  e.preventDefault(); const f = e.target, b = f.querySelector('button'), err = document.getElementById('err'), t = b.textContent; b.disabled = true; b.textContent = 'Sending…'; err.hidden = true;
  try {
    const j = await (await fetch('api.php?r=book_send', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(f))) })).json();
    if (!j.ok) throw new Error(j.error); [...f.parentElement.children].forEach((x) => (x.hidden = x.id !== 'ok'));
  } catch (x) { err.textContent = x instanceof TypeError || x instanceof SyntaxError ? 'Could not send. Please check your internet and try again.' : x.message; err.hidden = false; b.disabled = false; b.textContent = t; }
});
// quote.php: tells the studio that the page was opened (#me = the studio itself), and accepts
{ const q = document.getElementById('q'), send = async (r, d) => (await fetch('api.php?r=' + r, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ t: q.dataset.t, rev: +q.dataset.rev, ...d }) })).json();
  if (q && location.hash !== '#me') setTimeout(() => send('quote_seen', {}).catch(() => {}), 1200);
  document.getElementById('qaf')?.addEventListener('submit', async (e) => {
    e.preventDefault(); const f = e.target, b = f.querySelector('button'), err = document.getElementById('err'); b.disabled = true; err.hidden = true;
    try { const j = await send('quote_accept', { name: f.elements.name.value, agree: f.elements.agree.checked ? 1 : 0 }); if (!j.ok) throw new Error(j.error); history.replaceState(null, '', location.pathname + location.search); location.reload(); scrollTo(0, 0); } catch (x) { err.textContent = x instanceof TypeError || x instanceof SyntaxError ? 'Could not send. Please check your internet and try again.' : x.message; err.hidden = false; b.disabled = false; }
  }); }
