// bill.php and book.php
document.getElementById('print')?.addEventListener('click', () => print());
document.getElementById('bf')?.addEventListener('submit', async (e) => {
  e.preventDefault(); const f = e.target, b = f.querySelector('button'), err = document.getElementById('err'), t = b.textContent; b.disabled = true; b.textContent = 'Sending…'; err.hidden = true;
  try {
    const j = await (await fetch('api.php?r=book_send', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(f))) })).json();
    if (!j.ok) throw new Error(j.error); [...f.parentElement.children].forEach((x) => (x.hidden = x.id !== 'ok'));
  } catch (x) { err.textContent = x instanceof TypeError || x instanceof SyntaxError ? 'Could not send. Please check your internet and try again.' : x.message; err.hidden = false; b.disabled = false; b.textContent = t; }
});
