/**
 * Utilitários JavaScript compartilhados do SGT.
 */
window.SGT = window.SGT || {};

(function () {
    'use strict';

    // Controle do menu lateral responsivo (mobile)
    const sidebar = document.getElementById('sgtSidebar');
    const backdrop = document.getElementById('sgtSidebarBackdrop');
    const toggleBtn = document.getElementById('sgtSidebarToggle');

    function closeSidebar() {
        sidebar?.classList.remove('open');
        backdrop?.classList.remove('open');
    }

    toggleBtn?.addEventListener('click', function () {
        sidebar?.classList.toggle('open');
        backdrop?.classList.toggle('open');
    });

    backdrop?.addEventListener('click', closeSidebar);

    // Helper para carregar localidades filtradas por bairro em selects encadeados
    SGT.bindBairroLocalidade = function (bairroSelectId, localidadeSelectId, preselectedId) {
        const bairroEl = document.getElementById(bairroSelectId);
        const locEl = document.getElementById(localidadeSelectId);
        if (!bairroEl || !locEl) return;

        async function loadLocalidades(bairroId, selectedId) {
            const defaultLabel = locEl.dataset.emptyLabel || 'Selecione (opcional)';
            locEl.innerHTML = '<option value="">Carregando...</option>';
            if (!bairroId) {
                locEl.innerHTML = `<option value="">${defaultLabel}</option>`;
                return;
            }
            try {
                const url = `${SGT.baseUrl}/api/localidades.php?action=por_bairro&bairro_id=${encodeURIComponent(bairroId)}`;
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                locEl.innerHTML = `<option value="">${defaultLabel}</option>`;
                if (data.ok && Array.isArray(data.itens)) {
                    data.itens.forEach(function (item) {
                        const opt = document.createElement('option');
                        opt.value = item.id;
                        opt.textContent = `${item.nome} (${item.tipo})`;
                        if (item.latitude && item.longitude) {
                            opt.dataset.lat = item.latitude;
                            opt.dataset.lng = item.longitude;
                        }
                        if (selectedId && String(selectedId) === String(item.id)) {
                            opt.selected = true;
                        }
                        locEl.appendChild(opt);
                    });
                }
            } catch (e) {
                locEl.innerHTML = `<option value="">${defaultLabel}</option>`;
            }
        }

        bairroEl.addEventListener('change', function () {
            loadLocalidades(this.value, null);
        });

        if (bairroEl.value) {
            loadLocalidades(bairroEl.value, preselectedId || locEl.dataset.selected || null);
        }
    };

    // Mini seletor de coordenadas Leaflet reutilizável em formulários/modais
    SGT.initMiniMapPicker = function (containerId, latInputId, lngInputId, defaultLat, defaultLng) {
        if (typeof L === 'undefined') return null;
        const el = document.getElementById(containerId);
        const latInput = document.getElementById(latInputId);
        const lngInput = document.getElementById(lngInputId);
        if (!el || !latInput || !lngInput) return null;

        const initLat = parseFloat(latInput.value) || defaultLat || -20.3155;
        const initLng = parseFloat(lngInput.value) || defaultLng || -40.3128;

        const map = L.map(el).setView([initLat, initLng], 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap'
        }).addTo(map);

        let marker = null;
        function setPoint(lat, lng, updateInputs) {
            if (marker) {
                marker.setLatLng([lat, lng]);
            } else {
                marker = L.marker([lat, lng], { draggable: true }).addTo(map);
                marker.on('dragend', function (ev) {
                    const p = ev.target.getLatLng();
                    latInput.value = p.lat.toFixed(6);
                    lngInput.value = p.lng.toFixed(6);
                });
            }
            if (updateInputs) {
                latInput.value = lat.toFixed(6);
                lngInput.value = lng.toFixed(6);
            }
        }

        if (latInput.value && lngInput.value) {
            setPoint(initLat, initLng, false);
        }

        map.on('click', function (e) {
            setPoint(e.latlng.lat, e.latlng.lng, true);
        });

        return {
            map: map,
            setPoint: function (lat, lng, pan) {
                if (isNaN(lat) || isNaN(lng)) return;
                setPoint(lat, lng, true);
                if (pan) map.setView([lat, lng], 15);
            },
            invalidate: function () {
                setTimeout(function () { map.invalidateSize(); }, 200);
            }
        };
    };

    // Confirmação segura para formulários de exclusão
    document.addEventListener('submit', function (ev) {
        const form = ev.target;
        if (form && form.dataset && form.dataset.confirm) {
            if (!window.confirm(form.dataset.confirm)) {
                ev.preventDefault();
            }
        }
    });

    // Helper para escapar HTML em templates JS
    SGT.esc = function (str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    };
})();
