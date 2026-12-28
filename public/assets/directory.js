const directory = (() => {
  const byId = id => document.getElementById(id);
  const panel = byId('mapPanel');
  const dialog = byId('profileDialog');
  const content = byId('profileContent');
  const choices = byId('profileGroup');
  const list = byId('results');
  const markerByLawyer = new Map();
  let map, markers, results = [], located = [];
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

  function profile(lawyer, group = [lawyer]) {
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
    if (hasPoint(lawyer)) {
      const [lat, lon] = position(lawyer);
      const link = add(content, 'a', 'Ouvrir dans OpenStreetMap ↗', 'button button-primary');
      link.href = `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lon}#map=17/${lat}/${lon}`;
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
    }
    if (group.length > 1) {
      add(choices, 'h3', 'Autres avocats de ce groupe');
      for (const other of group) {
        if (other === lawyer) continue;
        const button = add(choices, 'button', name(other) + ' · ' + other.address.city);
        button.onclick = () => profile(other, group);
      }
    }
    if (!dialog.open) dialog.showModal();
    dialog.querySelector('button').focus();
    dialog.scrollTop = 0;
  }

  list.addEventListener('click', event => {
    const button = event.target.closest('[data-profile]');
    if (button) profile(results[Number(button.dataset.profile)]);
  });

  function highlight(event) {
    const card = event.target.closest('.lawyer-card');
    const index = card?.querySelector('[data-profile]')?.dataset.profile;
    const active = event.type === 'mouseover' || event.type === 'focusin';
    markerByLawyer.get(results[index])?.getElement()?.classList.toggle('highlight', active);
  }
  for (const type of ['mouseover', 'mouseout', 'focusin', 'focusout']) list.addEventListener(type, highlight);

  function draw() {
    markerByLawyer.clear();
    markers.clearLayers();
    const groups = [];
    for (const lawyer of located) {
      const point = map.latLngToLayerPoint(position(lawyer));
      const group = groups.find(item => item.point.distanceTo(point) < 44);
      if (group) group.people.push(lawyer);
      else groups.push({ point, people: [lawyer] });
    }
    for (const { people } of groups) {
      const first = people[0];
      const count = people.length;
      const title = count > 1 ? `${count} avocats · Afficher les fiches` : name(first);
      const icon = L.divIcon({
        className: 'office-pin' + (count > 1 ? ' grouped' : ''),
        html: count > 1 ? String(count) : '<span></span>',
        iconSize: [36, 36]
      });
      const marker = L.marker(position(first), { icon, title });
      marker.on('add', () => marker.getElement().setAttribute('aria-label', title));
      marker.addTo(markers);
      people.forEach(person => markerByLawyer.set(person, marker));
      marker.on('click', () => profile(first, people));
      marker.on('keydown', e => {
        if (e.originalEvent.key === ' ') {
          e.originalEvent.preventDefault();
          profile(first, people);
        }
      });
    }
  }

  function fit() {
    if (!located.length) return;
    map.invalidateSize();
    map.fitBounds(located.map(position), { padding: [40, 40], maxZoom: 16, animate: false });
    draw();
  }

  function reset() {
    if (dialog.open) dialog.close();
    results = [];
    located = [];
    markerByLawyer.clear();
    markers?.clearLayers();
    panel.hidden = true;
  }

  function show(lawyers) {
    results = lawyers;
    located = lawyers.filter(hasPoint);
    if (!located.length || !window.L) return;
    panel.hidden = false;
    byId('mapCount').textContent = `${located.length} sur ${results.length} localisés sur cette page`;
    byId('mapHint').textContent = 'Sélectionnez un repère pour voir la fiche. Les chiffres indiquent les groupes d’avocats.';
    if (!map) {
      map = L.map('map', { scrollWheelZoom: false, zoomAnimation: false });
      markers = L.layerGroup().addTo(map);
      const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
      });
      tiles.on('tileerror', () => {
        byId('mapHint').textContent = 'Fond de carte partiellement indisponible. Les fiches restent accessibles dans la liste.';
      });
      tiles.addTo(map);
      map.whenReady(() => map.on('zoomend', draw));
      byId('recenter').onclick = fit;
    }
    fit();
  }

  return { reset, show };
})();
