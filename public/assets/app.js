const state = { csrf: null, user: null, coordinates: null };
const $ = (selector) => document.querySelector(selector);

async function api(path, options = {}) {
  const config = { credentials: 'same-origin', ...options, headers: { ...(options.headers || {}) } };
  if (config.body && typeof config.body !== 'string') {
    config.headers['Content-Type'] = 'application/json';
    config.body = JSON.stringify(config.body);
  }
  if (config.method && !['GET', 'HEAD'].includes(config.method)) {
    if (!state.csrf) await loadCsrf();
    config.headers['X-CSRF-Token'] = state.csrf;
  }
  const response = await fetch(path, config);
  const data = response.status === 204 ? null : await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(data?.error || `Erreur HTTP ${response.status}`);
  return data;
}

async function loadCsrf() {
  const response = await fetch('/auth/csrf', { credentials: 'same-origin' });
  const data = await response.json();
  state.csrf = data.csrf_token;
}

async function loadSpecialties() {
  try {
    const { specialties } = await api('/specialties');
    const select = $('#specialty');
    specialties.forEach(({ id, name }) => select.add(new Option(name, id)));
  } catch { $('#locationStatus').textContent = 'Le référentiel est momentanément indisponible.'; }
}

async function loadUser() {
  try {
    const { user } = await api('/auth/me');
    setUser(user);
  } catch { setUser(null); }
}

function setUser(user) {
  $("#claim-list").replaceChildren();
  state.user = user;
  $('#accountButton').textContent = user ? 'Mon espace' : 'Se connecter';
  $('#authForms').hidden = Boolean(user);
  $('#accountPanel').hidden = !user;
  if (user) {
    $('#accountEmail').textContent = user.email;
    $('#accountRole').textContent = ({ client: 'Particulier', lawyer: 'Avocat', admin: 'Administrateur' })[user.role];
    $('#dashboardLink').textContent = user.role === 'client' ? 'Voir mes rendez-vous' : user.role === 'lawyer' ? 'Gérer mon activité' : 'Ouvrir l’administration';
  }
}

let page = 1;
let requestNumber = 0;
$('#city').addEventListener('input', () => { state.coordinates = null; $('#locationStatus').textContent = ''; });
$('#search').addEventListener('submit', (event) => { event.preventDefault(); search(1); });
$('#previousPage').addEventListener('click', () => search(page - 1));
$('#nextPage').addEventListener('click', () => search(page + 1));

async function search(target, scroll = true) {
  const request = ++requestNumber;
  const params = new URLSearchParams();
  const name = $('#lawyerName').value.trim();
  if (name) params.set('name', name);
  const specialty = $('#specialty').value;
  const city = $('#city').value.trim();
  if (specialty) params.set('specialty_id', specialty);

  if (city && !state.coordinates) params.set('city', city);
  if (state.coordinates) {
    params.set('latitude', state.coordinates.latitude);
    params.set('longitude', state.coordinates.longitude);
    params.set('radius_km', '50');
  }
  const section = $('#resultsSection');
  const container = $('#results');
  section.hidden = false;
  directory.search(params);
  params.set('page', target);
  container.innerHTML = '<div class="empty-state">Recherche en cours…</div>';
  if (scroll) section.scrollIntoView({ behavior: 'smooth' });
  try {
    const { lawyers } = await api(`/lawyers?${params}`);
    if (request !== requestNumber) return;
    page = target;
    $('#previousPage').disabled = page <= 1;
    $('#nextPage').disabled = !directory.hasNext(page, lawyers.length);
    $('#currentPage').textContent = 'Page ' + page;
    renderLawyers(lawyers);
  } catch (error) { if (request !== requestNumber) return; container.innerHTML = `<div class="empty-state">${escapeHtml(error.message)}</div>`; }
}

function renderLawyers(lawyers) {
  directory.show(lawyers);
  if (!lawyers.length) {
    $('#results').innerHTML = '<div class="empty-state"><strong>Aucun avocat trouvé.</strong><br>Élargissez votre zone ou choisissez une autre spécialité.</div>';
    return;
  }
  $('#results').innerHTML = lawyers.map((lawyer, index) => {
    const detail = lawyer.profile_url
      ? `<a href="${lawyer.profile_url}" class="button button-ghost profile-link" data-profile="${index}">Voir la fiche →</a>`
      : `<button type="button" class="button button-ghost profile-link" data-profile="${index}">Voir la fiche →</button>`;
    if (lawyer.source === 'CNB') {
      const location = [lawyer.address.postal_code, lawyer.address.city].filter(Boolean).join(' ');
      const distance = lawyer.distance_km == null ? '' : ` · ${lawyer.distance_km} km`;
      const date = lawyer.snapshot.split('-').reverse().join('/');
      return `<article class="lawyer-card">
        <div><p class="eyebrow">Barreau de ${escapeHtml(lawyer.bar_name)}</p>
        <h3>Me ${escapeHtml(lawyer.first_name)} ${escapeHtml(lawyer.last_name)}</h3></div>
        <p class="lawyer-meta">${escapeHtml(location)}${distance}</p>
        <div class="lawyer-modes">${lawyer.specialties.map(s => `<span>${escapeHtml(s)}</span>`).join('')}</div>
        <small>CNB · ${escapeHtml(date)} · Sans réservation en ligne</small>
        ${detail}
      </article>`;
    }
    const modes = [lawyer.consultation_modes.video && 'Visioconférence', lawyer.consultation_modes.in_person && 'En cabinet'].filter(Boolean);
    const distance = lawyer.distance_km == null ? '' : ` · ${lawyer.distance_km} km`;
    return `<article class="lawyer-card"><div><p class="eyebrow">${escapeHtml(lawyer.bar_name)}</p><h3>Me ${escapeHtml(lawyer.first_name)} ${escapeHtml(lawyer.last_name)}</h3></div><p class="lawyer-meta">${escapeHtml(lawyer.address.city)}${distance}</p><div class="lawyer-modes">${modes.map(mode => `<span>${mode}</span>`).join('')}</div><button class="button button-primary" data-lawyer="${lawyer.id}">Voir les disponibilités</button>${detail}</article>`;
  }).join('');
}

$('#results').addEventListener('click', async (event) => {
  const button = event.target.closest('[data-lawyer]');
  if (!button) return;
  try {
    const { services } = await api(`/lawyers/${button.dataset.lawyer}/services`);
    button.textContent = services.length ? `${services.length} prestation${services.length > 1 ? 's' : ''} disponible${services.length > 1 ? 's' : ''}` : 'Aucune prestation disponible';
  } catch (error) { button.textContent = error.message; }
});

$('#locateButton').addEventListener('click', () => {
  const status = $('#locationStatus');
  if (!navigator.geolocation) { status.textContent = 'La géolocalisation n’est pas disponible.'; return; }
  status.textContent = 'Localisation en cours…';
  navigator.geolocation.getCurrentPosition(({ coords }) => {
    state.coordinates = { latitude: coords.latitude.toFixed(6), longitude: coords.longitude.toFixed(6) };
    $('#city').value = 'Autour de moi';
    status.textContent = 'Rayon de 50 km. Effacez le champ pour désactiver la localisation.';
    search(1);
  }, () => { status.textContent = 'Impossible d’obtenir votre position.'; }, { timeout: 8000 });
});

const dialog = $('#authDialog');
$('#accountButton').addEventListener('click', () => dialog.showModal());
$('.dialog-close').addEventListener('click', () => dialog.close());
dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
document.querySelectorAll('.tabs button').forEach(button => button.addEventListener('click', () => {
  document.querySelectorAll('.tabs button').forEach(tab => tab.classList.toggle('active', tab === button));
  $('#loginForm').hidden = button.dataset.tab !== 'login';
  $('#registerForm').hidden = button.dataset.tab !== 'register';
  $('#authError').textContent = '';
}));

$('#loginForm').addEventListener('submit', async (event) => {
  event.preventDefault(); const form = new FormData(event.target);
  try { const { user } = await api('/auth/login', { method: 'POST', body: Object.fromEntries(form) }); await loadCsrf(); setUser(user); }
  catch (error) { $('#authError').textContent = error.message; }
});

$('#registerForm').addEventListener('submit', async (event) => {
  event.preventDefault(); const form = new FormData(event.target); const role = form.get('role');
  try {
    await api(`/auth/register/${role}`, { method: 'POST', body: { email: form.get('email'), password: form.get('password') } });
    const { user } = await api('/auth/login', { method: 'POST', body: { email: form.get('email'), password: form.get('password') } });
    await loadCsrf(); setUser(user);
  } catch (error) { $('#authError').textContent = error.message; }
});

$('#logoutButton').addEventListener('click', async () => { await api('/auth/logout', { method: 'POST' }); state.csrf = null; setUser(null); dialog.close(); });
$('#dashboardLink').addEventListener('click', async (event) => { event.preventDefault(); if (state.user?.role === 'admin') return listClaims(); dialog.close(); alert('Le tableau de bord visuel arrive dans la prochaine étape. Toutes vos données sont déjà disponibles dans l’API.'); });

function escapeHtml(value) { const node = document.createElement('span'); node.textContent = String(value ?? ''); return node.innerHTML; }

loadSpecialties(); loadUser(); loadCsrf(); search(1, false);

async function listClaims() {
  const box = $('#claim-list');
  box.textContent = 'Chargement…';
  try {
    const { claims, reports, hidden } = await api('/admin/claims');
    if (state.user?.role !== 'admin') return;
    box.textContent = 'Revendications · ' + claims.length;
    const firms = document.createElement('details');
    const summary = document.createElement('summary');
    summary.textContent = 'Coordonnées des cabinets';
    firms.append(summary);
    firms.ontoggle = () => { if (firms.open) loadFirmContacts(firms); };
    box.append(firms);
    for (const profile of new Set([...reports.map(item => item.profile), ...hidden])) {
      const row = document.createElement('p');
      const link = document.createElement('a');
      link.href = '/avocats/fiche-c' + profile;
      link.target = '_blank';
      link.rel = 'noopener';
      link.textContent = (hidden.includes(profile) ? 'Coordonnées masquées' : 'Retrait demandé') + ' · ' + profile + ' ↗';
      row.append(link);
      for (const action of hidden.includes(profile) ? ['restore'] : ['hide','restore']) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button-ghost';
        button.textContent = action === 'hide' ? 'Masquer' : hidden.includes(profile) ? 'Rétablir' : 'Classer sans suite';
        button.onclick = async () => {
          if (!confirm(button.textContent + ' ?')) return;
          try {
            await api('/admin/claims/' + profile, {method:'POST', body:{action}});
            await listClaims();
          } catch (error) { alert(error.message); }
        };
        row.append(button);
      }
      box.append(row);
    }
    for (const item of claims) {
      const row = document.createElement('section');
      const title = document.createElement('p');
      title.textContent = '#' + item.id + ' · ' + item.email + ' · ' + (item.status === 'pending' ? 'En attente' : 'Validée');
      row.append(title);
      if (item.path) {
        const link = document.createElement('a');
        link.href = item.path;
        link.target = '_blank';
        link.rel = 'noopener';
        link.textContent = item.path.split('/').pop() + ' ↗';
        row.append(link);
      }
      const actions = item.status === 'pending' ? {approved:'Valider', rejected:'Refuser'} : {revoked:'Révoquer'};
      for (const [action, label] of Object.entries(actions)) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button-ghost';
        button.textContent = label;
        button.onclick = async () => {
          const body = {action, claim:item.id};
          if (action === 'approved') {
            body.code = prompt('Appelez le cabinet via un numéro vérifié indépendamment. Confirmez l’identité, la fiche et le compte avec l’avocat. Saisissez le code lu dans son espace.');
            if (!body.code) return;
            body.verified = true;
          } else if (!confirm(label + ' la demande nº ' + item.id + ' ?')) return;
          try {
            await api('/admin/claims/' + item.profile, {method:'POST', body});
            await listClaims();
          } catch (error) { alert(error.message); }
        };
        row.append(button);
      }
      box.append(row);
    }
  } catch (error) { box.textContent = error.message; }
}

async function loadFirmContacts(panel, selected = 'pending') {
  const view = document.createElement('div');
  panel.replaceChildren(panel.querySelector('summary'), view);
  view.textContent = 'Chargement…';
  try {
    const { proposals } = await api('/admin/firm-contacts');
    if (state.user?.role !== 'admin' || !panel.isConnected) return;
    const labels = { pending: 'À vérifier', approved: 'Validées', rejected: 'Refusées', blocked: 'Bloquées' };
    const filter = document.createElement('select');
    filter.setAttribute('aria-label', 'État des coordonnées');
    for (const [status, label] of Object.entries(labels)) {
      filter.add(new Option(label + ' (' + proposals.filter(p => p.status === status).length + ')', status));
    }
    filter.value = selected;
    const list = document.createElement('div');
    view.replaceChildren(filter, list);
    filter.onchange = () => {
      list.replaceChildren();
      for (const item of proposals.filter(p => p.status === filter.value)) {
        const card = document.createElement('article');
        const link = (href, label) => {
          const a = document.createElement('a');
          a.href = href;
          a.target = '_blank';
          a.rel = 'noopener noreferrer';
          a.textContent = label + ' ↗';
          a.className = 'button button-ghost';
          return a;
        };
        const title = document.createElement('h3');
        title.textContent = item.name || 'Cabinet';
        const info = document.createElement('p');
        info.textContent = [item.address, item.phone, item.email, item.website].filter(Boolean).join(' · ');
        card.append(title, info, link('/cabinets/' + item.siren, 'SIREN ' + item.siren),
          link(item.source, 'OpenStreetMap · ' + item.checked));
        const actions = item.status === 'blocked' ? { restore: 'Remettre en attente' } :
          { approved: 'Publier', rejected: item.status === 'approved' ? 'Retirer' : 'Refuser', blocked: 'Bloquer' };
        for (const [action, label] of Object.entries(actions)) {
          if (action === item.status) continue;
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'button button-ghost';
          button.textContent = label;
          button.onclick = async () => {
            const publish = action === 'approved';
            if (!confirm(publish
              ? 'Je confirme avoir vérifié par un canal indépendant le lieu et toutes les coordonnées du cabinet, leur usage collectif, la base légale, l’information des personnes concernées et l’absence d’opposition. Publier pour 180 jours maximum ?'
              : label + ' les coordonnées de ce lieu ?')) return;
            button.disabled = true;
            try {
              await api('/admin/firm-contacts/' + item.proposal, {method: 'POST', body: {action, verified: publish}});
              await loadFirmContacts(panel, filter.value);
            } catch (error) { alert(error.message); button.disabled = false; }
          };
          card.append(button);
        }
        list.append(card);
      }
    };
    filter.onchange();
  } catch (error) { view.textContent = error.message; }
}
