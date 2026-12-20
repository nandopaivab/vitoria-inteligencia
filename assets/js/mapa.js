/**
 * Mapa Territorial Interativo (Leaflet + OpenStreetMap + GeoJSON).
 */
(function () {
    'use strict';

    const mapEl = document.getElementById('mapaTerritorial');
    if (!mapEl || typeof L === 'undefined') return;

    const map = L.map('mapaTerritorial', { zoomControl: true })
        .setView([SGT.defaultLat, SGT.defaultLng], SGT.defaultZoom);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'
    }).addTo(map);

    const locLayer = (typeof L.markerClusterGroup === 'function')
        ? L.markerClusterGroup({ maxClusterRadius: 42, disableClusteringAtZoom: 16, showCoverageOnHover: false })
        : L.layerGroup();

    const layers = {
        regioes: L.layerGroup().addTo(map),
        bairros: L.layerGroup().addTo(map),
        localidades: locLayer.addTo(map),
        visitas: L.layerGroup().addTo(map),
        eventos: L.layerGroup().addTo(map),
        demandas: L.layerGroup().addTo(map),
        geojson: L.layerGroup().addTo(map)
    };

    function localidadeStyle(tipo) {
        const t = String(tipo || '');
        if (t === 'Unidade de Saúde') return { color: '#DC2626', icon: 'bi-hospital-fill' };
        if (t === 'EMEF') return { color: '#1D4ED8', icon: 'bi-mortarboard-fill' };
        if (t === 'CMEI') return { color: '#0284C7', icon: 'bi-backpack-fill' };
        if (t === 'Escola / Educação') return { color: '#2563EB', icon: 'bi-book-fill' };
        if (t === 'Praça') return { color: '#16A34A', icon: 'bi-tree-fill' };
        if (t === 'Parque / Área Ambiental') return { color: '#15803D', icon: 'bi-flower1' };
        if (t === 'Equipamento Esportivo') return { color: '#EA580C', icon: 'bi-trophy-fill' };
        if (t === 'Assistência Social') return { color: '#BE185D', icon: 'bi-people-fill' };
        return { color: '#0D7C66', icon: 'bi-geo-alt-fill' };
    }

    const geojsonLayersById = {};
    let clickMarker = null;
    let selectedCoords = null;

    function createPin(bgColor, iconClass, size) {
        const s = size || 28;
        return L.divIcon({
            className: 'sgt-div-icon',
            html: `<div class="map-pin-icon" style="width:${s}px;height:${s}px;background:${bgColor};"><i class="bi ${iconClass}"></i></div>`,
            iconSize: [s, s],
            iconAnchor: [s / 2, s / 2],
            popupAnchor: [0, -s / 2]
        });
    }

    function fmtDate(d) {
        if (!d) return '—';
        const p = String(d).slice(0, 10).split('-');
        return p.length === 3 ? `${p[2]}/${p[1]}/${p[0]}` : d;
    }

    // Clique no mapa para selecionar ponto e cadastrar localidade / visita / demanda
    map.on('click', function (e) {
        selectedCoords = { lat: e.latlng.lat.toFixed(6), lng: e.latlng.lng.toFixed(6) };
        if (clickMarker) {
            clickMarker.setLatLng(e.latlng);
        } else {
            clickMarker = L.marker(e.latlng).addTo(map);
        }

        const perms = window.SGT_MAP_PERMS || {};
        let btns = '';
        if (perms.localidades) {
            btns += `<button type="button" class="btn btn-sm btn-outline-primary w-100 mb-1" onclick="SGTMap.openQuickModal('localidade')"><i class="bi bi-geo-alt me-1"></i>Cadastrar Localidade aqui</button>`;
        }
        if (perms.visitas) {
            btns += `<button type="button" class="btn btn-sm btn-teal w-100 mb-1" onclick="SGTMap.openQuickModal('visita')"><i class="bi bi-clipboard-check me-1"></i>Registrar Visita aqui</button>`;
        }
        if (perms.demandas) {
            btns += `<button type="button" class="btn btn-sm btn-primary w-100" onclick="SGTMap.openQuickModal('demanda')"><i class="bi bi-inboxes me-1"></i>Registrar Demanda aqui</button>`;
        }
        if (!btns) {
            btns = '<div class="small text-muted">Seu perfil permite apenas visualização no mapa.</div>';
        }

        clickMarker.bindPopup(`
            <div style="min-width:210px;">
                <div class="fw-bold text-navy mb-1"><i class="bi bi-crosshair me-1 text-teal"></i>Ponto selecionado</div>
                <div class="small text-muted mb-2">Lat: ${selectedCoords.lat}<br>Lng: ${selectedCoords.lng}</div>
                ${btns}
            </div>
        `).openPopup();
    });

    async function loadMapData() {
        const params = new URLSearchParams();
        const bairro = document.getElementById('filtroBairro')?.value || '';
        const tipoLoc = document.getElementById('filtroTipoLocalidade')?.value || '';
        const cat = document.getElementById('filtroCategoria')?.value || '';
        const statusDem = document.getElementById('filtroStatusDemanda')?.value || '';
        const dtIni = document.getElementById('filtroDataInicio')?.value || '';
        const dtFim = document.getElementById('filtroDataFim')?.value || '';

        if (bairro) params.set('bairro_id', bairro);
        if (tipoLoc) params.set('tipo_localidade', tipoLoc);
        if (cat) params.set('categoria_id', cat);
        if (statusDem) params.set('status_demanda', statusDem);
        if (dtIni) params.set('data_inicio', dtIni);
        if (dtFim) params.set('data_fim', dtFim);

        const res = await fetch(`${SGT.baseUrl}/api/mapa.php?${params.toString()}`, {
            headers: { 'Accept': 'application/json' }
        });
        const data = await res.json();
        if (!data.ok) return;

        // Limpar camadas de pontos
        layers.bairros.clearLayers();
        layers.localidades.clearLayers();
        layers.visitas.clearLayers();
        layers.eventos.clearLayers();
        layers.demandas.clearLayers();

        // 1. Bairros
        (data.bairros || []).forEach(function (b) {
            const m = L.circleMarker([parseFloat(b.latitude), parseFloat(b.longitude)], {
                radius: 7,
                color: '#0F2942',
                weight: 2,
                fillColor: '#3B82F6',
                fillOpacity: 0.35
            });
            m.bindPopup(`
                <div style="min-width:190px;">
                    <div class="fw-bold text-navy">${SGT.esc(b.nome)}</div>
                    <div class="small text-muted mb-2">${SGT.esc(b.regiao_administrativa || 'Vitória/ES')}</div>
                    <div class="small">
                        Localidades: <strong>${b.total_localidades}</strong><br>
                        Visitas: <strong>${b.total_visitas}</strong><br>
                        Demandas: <strong>${b.total_demandas}</strong>
                    </div>
                </div>
            `);
            m.addTo(layers.bairros);
        });

        // 2. Localidades (Equipamentos Públicos PMV + pontos cadastrados)
        (data.localidades || []).forEach(function (l) {
            const st = localidadeStyle(l.tipo);
            const m = L.marker([parseFloat(l.latitude), parseFloat(l.longitude)], {
                icon: createPin(st.color, st.icon, 26)
            });
            m.bindPopup(`
                <div style="min-width:220px;">
                    <span class="badge mb-1" style="background:${st.color}20;color:${st.color};">${SGT.esc(l.tipo)}</span>
                    <div class="fw-bold text-navy">${SGT.esc(l.nome)}</div>
                    <div class="small text-muted mb-2">${SGT.esc(l.bairro_nome)}${l.endereco ? ' · ' + SGT.esc(l.endereco) : ''}</div>
                    <div class="small mb-2">Visitas: <strong>${l.total_visitas}</strong> · Demandas: <strong>${l.total_demandas}</strong></div>
                    <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="SGTMap.showLocalidadeHistory(${l.id})">
                        <i class="bi bi-clock-history me-1"></i>Consultar histórico
                    </button>
                </div>
            `);
            m.addTo(layers.localidades);
        });

        // 3. Visitas
        (data.visitas || []).forEach(function (v) {
            const m = L.marker([parseFloat(v.lat), parseFloat(v.lng)], {
                icon: createPin('#0284C7', 'bi-clipboard-check', 26)
            });
            m.bindPopup(`
                <div style="min-width:210px;">
                    <span class="badge badge-soft-info mb-1">Visita · ${SGT.esc(v.status)}</span>
                    <div class="fw-bold text-navy">${SGT.esc(v.tipo_atividade)}</div>
                    <div class="small text-muted mb-1">${fmtDate(v.data_visita)} às ${SGT.esc(String(v.horario || '').slice(0, 5))}</div>
                    <div class="small mb-1"><strong>Bairro:</strong> ${SGT.esc(v.bairro_nome)}${v.localidade_nome ? ' · ' + SGT.esc(v.localidade_nome) : ''}</div>
                    <div class="small text-muted">${SGT.esc((v.descricao || '').slice(0, 120))}</div>
                </div>
            `);
            m.addTo(layers.visitas);
        });

        // 4. Reuniões e Eventos
        (data.eventos || []).forEach(function (ev) {
            const m = L.marker([parseFloat(ev.lat), parseFloat(ev.lng)], {
                icon: createPin('#7C3AED', 'bi-calendar-event', 26)
            });
            m.bindPopup(`
                <div style="min-width:210px;">
                    <span class="badge badge-soft-indigo mb-1 text-capitalize">${SGT.esc(ev.tipo)}</span>
                    <div class="fw-bold text-navy">${SGT.esc(ev.titulo)}</div>
                    <div class="small text-muted mb-1">${fmtDate(ev.data_inicio)} às ${SGT.esc(String(ev.hora_inicio || '').slice(0, 5))}</div>
                    <div class="small">${SGT.esc(ev.bairro_nome || '')} ${ev.local_texto ? '· ' + SGT.esc(ev.local_texto) : ''}</div>
                </div>
            `);
            m.addTo(layers.eventos);
        });

        // 5. Demandas (cor pela categoria)
        (data.demandas || []).forEach(function (d) {
            const color = d.cor_hex || '#DC2626';
            const m = L.marker([parseFloat(d.lat), parseFloat(d.lng)], {
                icon: createPin(color, 'bi-exclamation-circle', 28)
            });
            m.bindPopup(`
                <div style="min-width:220px;">
                    <span class="badge mb-1" style="background:${color}22;color:${color};">${SGT.esc(d.categoria_nome)}</span>
                    <div class="fw-bold text-navy">${SGT.esc(d.identificador)} — ${SGT.esc(d.titulo)}</div>
                    <div class="small text-muted mb-2">${SGT.esc(d.bairro_nome)} · ${fmtDate(d.data_registro)}</div>
                    <a href="${SGT.baseUrl}/admin/demandas.php?ver=${d.id}" class="btn btn-sm btn-primary w-100">Abrir detalhes da demanda</a>
                </div>
            `);
            m.addTo(layers.demandas);
        });

        // Atualizar contadores na barra lateral do mapa
        const setCount = (id, n) => { const el = document.getElementById(id); if (el) el.textContent = n; };
        setCount('cntBairros', (data.bairros || []).length);
        setCount('cntLocalidades', (data.localidades || []).length);
        setCount('cntVisitas', (data.visitas || []).length);
        setCount('cntEventos', (data.eventos || []).length);
        setCount('cntDemandas', (data.demandas || []).length);

        // Centralizar se um bairro específico foi filtrado
        if (bairro && (data.bairros || []).length === 1) {
            const b0 = data.bairros[0];
            map.setView([parseFloat(b0.latitude), parseFloat(b0.longitude)], 15);
        }

        renderGeojsonControls(data.camadas || []);
    }

    async function renderGeojsonControls(camadas) {
        const box = document.getElementById('geojsonLayerList');
        if (!box) return;
        if (!camadas.length) {
            box.innerHTML = '<div class="small text-muted">Nenhuma camada GeoJSON importada.</div>';
            return;
        }
        box.innerHTML = '';
        for (const c of camadas) {
            const row = document.createElement('div');
            row.className = 'form-check d-flex align-items-center justify-content-between mb-1';
            const checked = geojsonLayersById[c.id] ? map.hasLayer(geojsonLayersById[c.id]) : (Number(c.visivel_padrao) === 1);
            row.innerHTML = `
                <div>
                    <input class="form-check-input" type="checkbox" id="geo_${c.id}" ${checked ? 'checked' : ''}>
                    <label class="form-check-label small" for="geo_${c.id}">
                        <span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:${SGT.esc(c.cor_preenchimento)};border:1px solid ${SGT.esc(c.cor_borda)};"></span>
                        ${SGT.esc(c.nome)}
                    </label>
                </div>
            `;
            box.appendChild(row);
            const cb = row.querySelector('input');
            cb.addEventListener('change', function () {
                toggleGeojsonLayer(c, this.checked);
            });
            if (checked && !geojsonLayersById[c.id]) {
                await toggleGeojsonLayer(c, true);
            }
        }
    }

    async function toggleGeojsonLayer(camada, visible) {
        if (!visible) {
            if (geojsonLayersById[camada.id]) {
                layers.geojson.removeLayer(geojsonLayersById[camada.id]);
            }
            return;
        }
        if (geojsonLayersById[camada.id]) {
            geojsonLayersById[camada.id].addTo(layers.geojson);
            return;
        }
        try {
            const res = await fetch(`${SGT.baseUrl}/api/mapa.php?action=geojson&id=${camada.id}`);
            const geo = await res.json();
            const lyr = L.geoJSON(geo, {
                style: {
                    color: camada.cor_borda || '#0F2942',
                    weight: 2,
                    fillColor: camada.cor_preenchimento || '#0D7C66',
                    fillOpacity: parseFloat(camada.opacidade) || 0.25
                },
                onEachFeature: function (feature, layer) {
                    if (feature.properties) {
                        const entries = Object.entries(feature.properties).slice(0, 6)
                            .map(([k, v]) => `<div><strong>${SGT.esc(k)}:</strong> ${SGT.esc(v)}</div>`).join('');
                        if (entries) layer.bindPopup(`<div class="small">${entries}</div>`);
                    }
                }
            });
            geojsonLayersById[camada.id] = lyr;
            lyr.addTo(layers.geojson);
        } catch (err) {
            console.error('Erro ao carregar camada GeoJSON', err);
        }
    }

    // Bind toggles de camadas
    [
        ['toggleRegioes', 'regioes'],
        ['toggleBairros', 'bairros'],
        ['toggleLocalidades', 'localidades'],
        ['toggleVisitas', 'visitas'],
        ['toggleEventos', 'eventos'],
        ['toggleDemandas', 'demandas']
    ].forEach(function ([elId, key]) {
        const el = document.getElementById(elId);
        if (!el) return;
        el.addEventListener('change', function () {
            if (this.checked) {
                layers[key].addTo(map);
            } else {
                map.removeLayer(layers[key]);
            }
        });
    });

    async function loadRegioesIntensity() {
        try {
            const res = await fetch(`${SGT.baseUrl}/api/mapa.php?action=regioes_geojson`);
            const geo = await res.json();
            layers.regioes.clearLayers();
            const lyr = L.geoJSON(geo, {
                style: function (feat) {
                    const score = Number(feat.properties?.intensidade || 0);
                    let fill = '#94A3B8';
                    let opacity = 0.12;
                    if (score >= 16) { fill = '#0F2942'; opacity = 0.34; }
                    else if (score >= 6) { fill = '#0D9488'; opacity = 0.28; }
                    else if (score >= 1) { fill = '#38BDF8'; opacity = 0.22; }
                    return {
                        color: '#0F2942',
                        weight: 1.5,
                        dashArray: '4 4',
                        fillColor: fill,
                        fillOpacity: opacity
                    };
                },
                onEachFeature: function (feat, layer) {
                    const p = feat.properties || {};
                    layer.bindPopup(`
                        <div style="min-width:200px;">
                            <div class="fw-bold text-navy">${SGT.esc(p.descricao || p.regiao)}</div>
                            <div class="small mt-1">
                                Bairros: <strong>${p.bairros || 0}</strong><br>
                                Visitas: <strong>${p.visitas || 0}</strong><br>
                                Demandas: <strong>${p.demandas || 0}</strong><br>
                                Voluntários ativos: <strong>${p.voluntarios || 0}</strong><br>
                                Propostas: <strong>${p.propostas || 0}</strong>
                            </div>
                        </div>
                    `);
                }
            });
            lyr.addTo(layers.regioes);
            if (lyr.bringToBack) lyr.bringToBack();
        } catch (err) {
            console.error('Erro ao carregar regiões GeoJSON', err);
        }
    }

    // Filtros
    document.getElementById('formFiltrosMapa')?.addEventListener('submit', function (e) {
        e.preventDefault();
        loadRegioesIntensity();
    loadMapData();
    });
    document.getElementById('btnLimparFiltrosMapa')?.addEventListener('click', function () {
        document.getElementById('formFiltrosMapa')?.reset();
        map.setView([SGT.defaultLat, SGT.defaultLng], SGT.defaultZoom);
        loadRegioesIntensity();
    loadMapData();
    });

    // Histórico de localidade (Offcanvas)
    async function showLocalidadeHistory(id) {
        const body = document.getElementById('historicoLocalidadeBody');
        const title = document.getElementById('historicoLocalidadeLabel');
        const ocEl = document.getElementById('offcanvasHistoricoLocalidade');
        if (!body || !ocEl) return;

        title.textContent = 'Histórico da Localidade';
        body.innerHTML = '<div class="text-center py-4 text-muted">Carregando histórico...</div>';
        bootstrap.Offcanvas.getOrCreateInstance(ocEl).show();

        try {
            const res = await fetch(`${SGT.baseUrl}/api/localidades.php?action=historico&id=${id}`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            if (!data.ok) {
                body.innerHTML = `<div class="alert alert-danger">${SGT.esc(data.erro || 'Erro ao carregar')}</div>`;
                return;
            }
            const l = data.localidade;
            title.textContent = l.nome;

            const visHtml = (data.visitas || []).length
                ? data.visitas.map(v => `<div class="timeline-item"><div class="fw-semibold small">${SGT.esc(v.tipo_atividade)}</div><div class="small text-muted">${fmtDate(v.data_visita)} · ${SGT.esc(v.responsavel_nome || '')}</div><div class="small mt-1">${SGT.esc(v.descricao)}</div></div>`).join('')
                : '<p class="small text-muted">Nenhuma visita registrada nesta localidade.</p>';

            const demHtml = (data.demandas || []).length
                ? data.demandas.map(d => `<div class="border rounded-3 p-2 mb-2"><div class="d-flex justify-content-between"><a href="${SGT.baseUrl}/admin/demandas.php?ver=${d.id}" class="fw-semibold small text-decoration-none">${SGT.esc(d.identificador)}</a><span class="badge" style="background:${SGT.esc(d.cor_hex)}22;color:${SGT.esc(d.cor_hex)};">${SGT.esc(d.categoria_nome)}</span></div><div class="small">${SGT.esc(d.titulo)}</div><div class="small text-muted">${fmtDate(d.data_registro)} · Status: ${SGT.esc(d.status)}</div></div>`).join('')
                : '<p class="small text-muted">Nenhuma demanda vinculada a esta localidade.</p>';

            const evHtml = (data.eventos || []).length
                ? data.eventos.map(ev => `<div class="small border-bottom py-1"><strong>${SGT.esc(ev.titulo)}</strong> (${SGT.esc(ev.tipo)}) — ${fmtDate(ev.data_inicio)}</div>`).join('')
                : '<p class="small text-muted">Nenhum evento na agenda para esta localidade.</p>';

            body.innerHTML = `
                <div class="bg-light rounded-3 p-3 mb-3 small">
                    <div><strong>Tipo:</strong> ${SGT.esc(l.tipo)}</div>
                    <div><strong>Bairro:</strong> ${SGT.esc(l.bairro_nome)} (${SGT.esc(l.regiao_administrativa || '—')})</div>
                    ${l.endereco ? `<div><strong>Endereço:</strong> ${SGT.esc(l.endereco)}</div>` : ''}
                    ${l.latitude ? `<div><strong>Coordenadas:</strong> ${l.latitude}, ${l.longitude}</div>` : ''}
                </div>
                <h6 class="fw-bold text-navy mt-3 mb-2"><i class="bi bi-clipboard-check me-1 text-teal"></i>Visitas (${data.visitas.length})</h6>
                ${visHtml}
                <h6 class="fw-bold text-navy mt-3 mb-2"><i class="bi bi-inboxes me-1 text-teal"></i>Demandas (${data.demandas.length})</h6>
                ${demHtml}
                <h6 class="fw-bold text-navy mt-3 mb-2"><i class="bi bi-calendar3 me-1 text-teal"></i>Agenda (${data.eventos.length})</h6>
                ${evHtml}
            `;
        } catch (err) {
            body.innerHTML = '<div class="alert alert-danger">Falha de comunicação com o servidor.</div>';
        }
    }

    // Modais rápidos a partir de clique no mapa
    function openQuickModal(kind) {
        if (!selectedCoords) return;
        const mapIds = {
            localidade: ['modalQuickLocalidade', 'qLocLat', 'qLocLng'],
            visita: ['modalQuickVisita', 'qVisLat', 'qVisLng'],
            demanda: ['modalQuickDemanda', 'qDemLat', 'qDemLng']
        };
        const cfg = mapIds[kind];
        if (!cfg) return;
        const latEl = document.getElementById(cfg[1]);
        const lngEl = document.getElementById(cfg[2]);
        if (latEl) latEl.value = selectedCoords.lat;
        if (lngEl) lngEl.value = selectedCoords.lng;
        bootstrap.Modal.getOrCreateInstance(document.getElementById(cfg[0])).show();
    }

    // Submissão AJAX dos modais rápidos e GeoJSON
    function bindAjaxForm(formId, endpoint, modalId) {
        const form = document.getElementById(formId);
        if (!form) return;
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const alertBox = form.querySelector('.ajax-feedback');
            if (alertBox) alertBox.innerHTML = '';
            const btn = form.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;

            try {
                const fd = new FormData(form);
                const res = await fetch(endpoint, {
                    method: 'POST',
                    body: fd,
                    headers: { 'Accept': 'application/json', 'X-CSRF-Token': SGT.csrfToken }
                });
                const data = await res.json();
                if (!data.ok) {
                    if (alertBox) alertBox.innerHTML = `<div class="alert alert-danger py-2 small">${SGT.esc(data.erro || 'Erro ao salvar.')}</div>`;
                } else {
                    form.reset();
                    bootstrap.Modal.getInstance(document.getElementById(modalId))?.hide();
                    await loadMapData();
                }
            } catch (err) {
                if (alertBox) alertBox.innerHTML = '<div class="alert alert-danger py-2 small">Falha na requisição.</div>';
            } finally {
                if (btn) btn.disabled = false;
            }
        });
    }

    bindAjaxForm('formQuickLocalidade', `${SGT.baseUrl}/api/localidades.php`, 'modalQuickLocalidade');
    bindAjaxForm('formQuickVisita', `${SGT.baseUrl}/api/visitas.php`, 'modalQuickVisita');
    bindAjaxForm('formQuickDemanda', `${SGT.baseUrl}/api/demandas.php`, 'modalQuickDemanda');
    bindAjaxForm('formUploadGeojson', `${SGT.baseUrl}/api/mapa.php?action=upload_geojson`, 'modalGeojson');

    SGT.bindBairroLocalidade('qVisBairro', 'qVisLocalidade');
    SGT.bindBairroLocalidade('qDemBairro', 'qDemLocalidade');

    window.SGTMap = {
        reload: loadMapData,
        openQuickModal: openQuickModal,
        showLocalidadeHistory: showLocalidadeHistory
    };

    loadRegioesIntensity();
    loadMapData();
})();
