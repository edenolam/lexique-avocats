const directory = (() => {
  const byId = id => document.getElementById(id);
  const panel = byId('mapPanel');
  const dialog = byId('profileDialog');
  const content = byId('profileContent');
  const choices = byId('profileGroup');
  const list = byId('results');
  const markerByLawyer = new Map();
  let map, markers, results = [], points = [], filters, total;
  let controller, detailRequest = 0;
  const format = value => value.toLocaleString('fr-FR');
  const name = lawyer => `Me ${lawyer.first_name} ${lawyer.last_name}`;
  const position = lawyer => [lawyer.address.latitude, lawyer.address.longitude];
  const hasPoint = lawyer => position(lawyer).every(Number.isFinite);
  const date = value => value?.split('-').reverse().join('/');

  function add(parent, tag, text, className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    parent.append(node);
    return node;
  }

  function profile(lawyer) {
    const address = lawyer.address;
    content.replaceChildren();
    choices.replaceChildren();
    add(content, 'p', 'Barreau de ' + lawyer.bar_name, 'eyebrow');
    add(content, 'h2', name(lawyer)).id = 'profileName';
    if (lawyer.biography) add(content, 'p', lawyer.biography);
    const fields = add(content, 'dl', '');
    function field(label, value) {
      if (!value) return;
      add(fields, 'dt', label);
      add(fields, 'dd', value);
    }
    const specialties = lawyer.specialties ?? Array.from(byId('specialty').options)
      .filter(option => lawyer.specialty_ids?.includes(Number(option.value))).map(option => option.text);
    field('Cabinet', [address.line, [address.postal_code, address.city].filter(Boolean).join(' ')].filter(Boolean).join(', '));
    if (lawyer.distance_km != null) field('Distance à vol d’oiseau', lawyer.distance_km + ' km');
    field('Spécialités', specialties.join(' · ') || 'Non renseignées');
    field('Langues déclarées', lawyer.languages);
    field('Prestation de serment', date(lawyer.oath_date));
    if (lawyer.consultation_modes) {
      const modes = lawyer.consultation_modes;
      field('Consultations', [modes.in_person && 'En cabinet', modes.video && 'Visioconférence'].filter(Boolean).join(' · '));
    }
    if (lawyer.source === 'CNB') {
      add(content, 'p', `Source CNB du ${date(lawyer.snapshot)} · Sans réservation en ligne`, 'lawyer-meta');
    }
    if (lawyer.profile_url) {
      add(content, 'a', 'Consulter la fiche complète →', 'button button-primary').href = lawyer.profile_url;
    }
    if (hasPoint(lawyer)) {
      const [lat, lon] = position(lawyer);
      const link = add(content, 'a', 'Ouvrir dans OpenStreetMap ↗', 'button button-ghost');
      link.href = `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lon}#map=17/${lat}/${lon}`;
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
    }
    if (!dialog.open) dialog.showModal();
    dialog.querySelector('button').focus();
    dialog.scrollTop = 0;
  }

  list.addEventListener('click', event => {
    const button = event.target.closest('button[data-profile]');
    if (button) profile(results[Number(button.dataset.profile)]);
  });

  function highlight(event) {
    const card = event.target.closest('.lawyer-card');
    const index = card?.querySelector('[data-profile]')?.dataset.profile;
    const active = event.type === 'mouseover' || event.type === 'focusin';
    if (!results[index]) return;
    markerByLawyer.get(position(results[index]).join(','))?.getElement()?.classList.toggle('highlight', active);
  }
  for (const type of ['mouseover', 'mouseout', 'focusin', 'focusout']) list.addEventListener(type, highlight);

  function groupDialog(title) {
    content.replaceChildren();
    choices.replaceChildren();
    add(content, 'h2', title).id = 'profileName';
    if (!dialog.open) dialog.showModal();
    dialog.scrollTop = 0;
  }

  async function office(point, page = 1, nearby = []) {
    const [lat, lon, count] = point;
    const request = ++detailRequest;
    const params = new URLSearchParams(filters);
    params.set('office_lat', lat);
    params.set('office_lon', lon);
    params.set('per_page', 50);
    params.set('page', page);
    groupDialog('Chargement…');
    try {
      const { lawyers } = await api(`/lawyers?${params}`);
      if (request !== detailRequest || !dialog.open) return;
      if (!lawyers.length) {
        groupDialog('Résultat indisponible');
        return;
      }
      if (count === 1) {
        profile(lawyers[0]);
      } else {
        groupDialog(`${format(count)} avocats à cette adresse`);
        add(content, 'p', [lawyers[0].address.line, lawyers[0].address.city].filter(Boolean).join(', '));
        for (const lawyer of lawyers) {
          const button = add(choices, 'button', name(lawyer));
          button.onclick = () => {
            profile(lawyer);
            add(choices, 'button', '← Tous les avocats à cette adresse').onclick = () => office(point, page, nearby);
          };
        }
        if (page > 1) add(choices, 'button', '← Précédents').onclick = () => office(point, page - 1, nearby);
        if (page * 50 < count) add(choices, 'button', 'Suivants →').onclick = () => office(point, page + 1, nearby);
      }
      if (nearby.length > 1) {
        add(choices, 'h3', 'Autres positions à proximité');
        nearby.forEach((other, index) => {
          if (other !== point) {
            add(choices, 'button', `Position ${index + 1} · ${other[2]} avocat(s)`).onclick = () => office(other, 1, nearby);
          }
        });
      }
    } catch (error) {
      if (request === detailRequest && dialog.open) groupDialog('Fiche indisponible. Réessayez.');
    }
  }

  function expand(group) {
    if (group.points.length === 1 || map.getZoom() === map.getMaxZoom()) {
      office(group.points[0], 1, group.points);
      return;
    }
    const bounds = L.latLngBounds(group.points.map(([lat, lon]) => [lat, lon]));
    const zoom = Math.max(map.getZoom() + 1, map.getBoundsZoom(bounds, false, [90, 90]));
    map.setView(bounds.getCenter(), zoom, { animate: false });
  }

  function draw() {
    markerByLawyer.clear();
    markers.clearLayers();
    if (!points.length) return;
    const groups = [];
    const size = map.getSize();
    // Use the most populated office as the anchor. Only visible anchors enter the DOM.
    for (const point of points) {
      const [lat, lon, count] = point;
      const pixel = map.latLngToContainerPoint([lat, lon]);
      if (pixel.x < 0 || pixel.y < 0 || pixel.x > size.x || pixel.y > size.y) continue;
      const group = groups.find(item => Math.abs(item.pixel.x - pixel.x) < 60 && Math.abs(item.pixel.y - pixel.y) < 46);
      if (group) {
        group.points.push(point);
        group.count += count;
      } else {
        groups.push({ pixel, points: [point], count });
      }
    }
    for (const group of groups) {
      const { count } = group;
      const [lat, lon] = group.points[0];
      const zoom = group.points.length > 1 && map.getZoom() < map.getMaxZoom();
      const title = count === 1 ? 'Voir la fiche' : `${format(count)} avocats · ${zoom ? 'Zoomer' : 'Voir les fiches'}`;
      const icon = L.divIcon({
        className: 'office-pin' + (count > 1 ? ' grouped' : '') + (zoom ? ' cluster' : ''),
        html: count > 1 ? format(count) : '<span></span>',
        iconSize: [count >= 1000 ? 56 : 38, 38]
      });
      const marker = L.marker([lat, lon], { icon, title });
      marker.on('add', () => marker.getElement().setAttribute('aria-label', title));
      marker.addTo(markers);
      group.points.forEach(([y, x]) => markerByLawyer.set(`${y},${x}`, marker));
      marker.on('click', () => expand(group));
      marker.on('keydown', e => {
        if (e.originalEvent.key === ' ') {
          e.originalEvent.preventDefault();
          expand(group);
        }
      });
    }
  }

  function fit() {
    if (!points.length) return;
    map.invalidateSize();
    const bounds = L.latLngBounds(points.map(([lat, lon]) => [lat, lon]));
    map.fitBounds(bounds, { padding: [34, 34], maxZoom: 16, animate: false });
    draw();
  }

  function init() {
    map = L.map('map', { scrollWheelZoom: false, zoomAnimation: false, minZoom: 0,
      maxBounds: [[-85, -180], [85, 180]] });
    markers = L.layerGroup().addTo(map);
    const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19, noWrap: true,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    });
    tiles.on('tileerror', () => {
      byId('mapHint').textContent = 'Fond de carte partiellement indisponible. Les fiches restent accessibles dans la liste.';
    });
    tiles.addTo(map);
    map.whenReady(() => map.on('moveend', draw));
    byId('recenter').onclick = fit;
  }

  async function search(params) {
    results = [];
    if (dialog.open) dialog.close();
    ++detailRequest;
    const key = params.toString();
    if (filters === key) return;
    filters = key;
    controller?.abort();
    const request = controller = new AbortController();
    total = undefined;
    points = [];
    markers?.clearLayers();
    markerByLawyer.clear();
    panel.hidden = true;
    byId('resultCount').textContent = 'Recherche…';
    try {
      const data = await api(`/lawyers?view=map&${key}`, { signal: request.signal });
      if (request.signal.aborted) return;
      total = data.total;
      byId('resultCount').textContent = `${format(total)} résultat${total > 1 ? 's' : ''}`;
      if (results.length) byId('nextPage').disabled = !hasNext(page, results.length);
      if (!data.points.length || !window.L) return;
      points = data.points.sort((a, b) => b[2] - a[2]);
      const located = points.reduce((n, p) => n + p[2], 0);
      panel.hidden = false;
      byId('mapCount').textContent = `${format(located)} sur ${format(total)} localisés`;
      byId('mapHint').textContent = 'Cliquez sur un groupe pour zoomer ou sur un repère pour consulter les fiches. La carte couvre toutes les pages.';
      if (!map) init();
      fit();
    } catch (error) {
      if (request.signal.aborted) return;
      filters = undefined;
      panel.hidden = true;
      byId('resultCount').textContent = 'Carte indisponible';
    }
  }

  function hasNext(current, length) {
    return total == null ? length === 20 : current * 20 < total;
  }

  return { search, hasNext, show: lawyers => { results = lawyers; } };
})();
