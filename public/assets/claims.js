'use strict';

async function request(path, method = 'GET', body = {}) {
  const options = { method };
  if (method !== 'GET') {
    const { csrf_token } = await (await fetch('/auth/csrf')).json();
    options.headers = { 'X-CSRF-Token': csrf_token, 'Content-Type': 'application/json' };
    options.body = JSON.stringify(body);
  }
  const res = await fetch(path, options);
  const data = res.status === 204 ? {} : await res.json();
  if (!res.ok) throw new Error(data.error || 'Opération impossible.');
  return data;
}

const panel = document.querySelector('.contact-panel');
const endpoint = '/claims/' + panel.dataset.profile;
const auth = document.querySelector('#claim-auth');
const edit = document.querySelector('#claim-edit');
const send = document.querySelector('#claim-send');
const logout = document.querySelector('#claim-out');
const message = document.querySelector('#claim-status');

async function run(action) {
  const buttons = panel.querySelectorAll('button');
  buttons.forEach(b => b.disabled = true);
  try { await action(); }
  catch (error) { message.textContent = error.message; }
  finally { buttons.forEach(b => b.disabled = false); }
}

async function show() {
  auth.hidden = edit.hidden = send.hidden = logout.hidden = true;
  message.textContent = '';
  const session = await fetch('/auth/me');
  if (session.status === 401) { auth.hidden = false; return; }
  const { user } = await session.json();
  if (!user) { auth.hidden = false; return; }
  logout.hidden = false;
  if (user.role !== 'lawyer') {
    message.textContent = 'Un compte avocat est nécessaire.';
    return;
  }
  const { status, id, hidden, verification_code } = await request(endpoint);
  if (status === 'approved') {
    edit.hidden = hidden;
    message.textContent = hidden ? 'Coordonnées masquées par l’administration.' : 'Votre demande est validée.';
  } else if (status === 'pending') {
    message.textContent = 'Demande nº ' + id + ' en attente. Code à communiquer uniquement lors du contrôle par l’administration : ' + verification_code + '. Revenez ici pour suivre votre demande.';
  } else {
    send.hidden = false;
    message.textContent = status === 'available' ? user.email : 'Demande refusée ou accès révoqué.';
  }
}

panel.querySelector('details').addEventListener('toggle', e => {
  if (e.target.open) run(show);
});
auth.onsubmit = e => {
  e.preventDefault();
  run(async () => {
    const fields = Object.fromEntries(new FormData(auth));
    if (e.submitter?.value === 'register') await request('/auth/register/lawyer', 'POST', fields);
    await request('/auth/login', 'POST', fields);
    auth.reset();
    await show();
  });
};
send.onclick = () => run(async () => { await request(endpoint, 'POST'); await show(); });
logout.onclick = () => run(async () => { await request('/auth/logout', 'POST'); location.reload(); });
edit.onsubmit = e => {
  e.preventDefault();
  run(async () => { await request(endpoint, 'PUT', Object.fromEntries(new FormData(edit))); location.reload(); });
};

document.querySelector('#report-contact')?.addEventListener('click', async () => {
  if (!confirm('Transmettre une demande de vérification ou de retrait à l’administration ?')) return;
  const result = document.querySelector('#report-result');
  try {
    await request(endpoint + '/report', 'POST');
    result.textContent = 'Demande transmise à l’administration pour vérification.';
  } catch (error) { result.textContent = error.message; }
});
