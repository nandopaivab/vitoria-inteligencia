/**
 * Calendário interativo (Mensal, Semanal e Diário) da Agenda Institucional.
 */
(function () {
    'use strict';

    const container = document.getElementById('agendaCalendarView');
    if (!container) return;

    const meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
    const diasSem = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    let viewMode = 'month'; // month | week | day
    let currentDate = new Date();
    let cachedEvents = [];

    function isoDate(d) {
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function getRange() {
        const y = currentDate.getFullYear();
        const m = currentDate.getMonth();
        if (viewMode === 'month') {
            const first = new Date(y, m, 1);
            const start = new Date(first);
            start.setDate(1 - first.getDay());
            const end = new Date(start);
            end.setDate(start.getDate() + 41);
            return { start, end, title: `${meses[m]} de ${y}` };
        }
        if (viewMode === 'week') {
            const start = new Date(currentDate);
            start.setDate(start.getDate() - start.getDay());
            const end = new Date(start);
            end.setDate(start.getDate() + 6);
            return { start, end, title: `${start.toLocaleDateString('pt-BR')} a ${end.toLocaleDateString('pt-BR')}` };
        }
        const start = new Date(currentDate);
        return { start, end: new Date(start), title: start.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }) };
    }

    async function fetchAndRender() {
        const range = getRange();
        const titleEl = document.getElementById('agendaPeriodoTitulo');
        if (titleEl) titleEl.textContent = range.title;

        const tipo = document.getElementById('agendaFiltroTipo')?.value || '';
        const params = new URLSearchParams({
            inicio: isoDate(range.start),
            fim: isoDate(range.end)
        });
        if (tipo) params.set('tipo', tipo);

        container.innerHTML = '<div class="text-center py-5 text-muted">Carregando agenda...</div>';
        try {
            const res = await fetch(`${SGT.baseUrl}/api/agenda.php?${params.toString()}`, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            cachedEvents = data.ok ? (data.eventos || []) : [];
        } catch (e) {
            cachedEvents = [];
        }

        if (viewMode === 'month') renderMonth(range);
        else if (viewMode === 'week') renderWeek(range);
        else renderDay(range);
    }

    function eventsForDate(dateStr) {
        return cachedEvents.filter(ev => ev.data_inicio <= dateStr && ev.data_fim >= dateStr);
    }

    function renderMonth(range) {
        const todayIso = isoDate(new Date());
        let html = '<div class="calendar-grid">';
        diasSem.forEach(d => { html += `<div class="calendar-dow">${d}</div>`; });

        const cursor = new Date(range.start);
        for (let i = 0; i < 42; i++) {
            const dIso = isoDate(cursor);
            const other = cursor.getMonth() !== currentDate.getMonth() ? ' other-month' : '';
            const todayCls = dIso === todayIso ? ' is-today' : '';
            const evs = eventsForDate(dIso);

            html += `<div class="calendar-cell${other}${todayCls}">`;
            html += `<div class="d-flex justify-content-between align-items-center mb-1">
                <span class="small fw-semibold">${cursor.getDate()}</span>
                ${window.SGT_AGENDA_CAN_CREATE ? `<button type="button" class="btn btn-link btn-sm p-0 text-muted" title="Novo compromisso" onclick="SGTAgenda.newOnDate('${dIso}')"><i class="bi bi-plus"></i></button>` : ''}
            </div>`;

            evs.slice(0, 4).forEach(function (ev, idx) {
                const evIndex = cachedEvents.indexOf(ev);
                html += `<a class="calendar-event-pill" style="background:${SGT.esc(ev.cor)};" onclick="SGTAgenda.showDetail(${evIndex})" title="${SGT.esc(ev.hora_inicio + ' ' + ev.titulo)}">${SGT.esc(ev.hora_inicio)} ${SGT.esc(ev.titulo)}</a>`;
            });
            if (evs.length > 4) {
                html += `<div class="small text-muted" style="font-size:0.7rem;">+${evs.length - 4} mais</div>`;
            }
            html += '</div>';
            cursor.setDate(cursor.getDate() + 1);
        }
        html += '</div>';
        container.innerHTML = html;
    }

    function renderWeek(range) {
        const todayIso = isoDate(new Date());
        let html = '<div class="row g-2">';
        const cursor = new Date(range.start);
        for (let i = 0; i < 7; i++) {
            const dIso = isoDate(cursor);
            const evs = eventsForDate(dIso);
            const isToday = dIso === todayIso;
            html += `<div class="col-md">
                <div class="border rounded-3 h-100 ${isToday ? 'border-success bg-success bg-opacity-10' : 'bg-white'}">
                    <div class="p-2 border-bottom d-flex justify-content-between align-items-center">
                        <div class="small fw-bold text-navy">${diasSem[cursor.getDay()]} ${cursor.getDate()}/${cursor.getMonth() + 1}</div>
                        ${window.SGT_AGENDA_CAN_CREATE ? `<button type="button" class="btn btn-link btn-sm p-0" onclick="SGTAgenda.newOnDate('${dIso}')"><i class="bi bi-plus-circle"></i></button>` : ''}
                    </div>
                    <div class="p-2">
                        ${evs.length ? evs.map(ev => {
                            const idx = cachedEvents.indexOf(ev);
                            return `<div class="p-2 rounded-2 mb-2 text-white small" style="background:${SGT.esc(ev.cor)};cursor:pointer;" onclick="SGTAgenda.showDetail(${idx})">
                                <div class="fw-bold">${SGT.esc(ev.hora_inicio)}</div>
                                <div>${SGT.esc(ev.titulo)}</div>
                            </div>`;
                        }).join('') : '<div class="small text-muted text-center py-3">Livre</div>'}
                    </div>
                </div>
            </div>`;
            cursor.setDate(cursor.getDate() + 1);
        }
        html += '</div>';
        container.innerHTML = html;
    }

    function renderDay(range) {
        const dIso = isoDate(range.start);
        const evs = eventsForDate(dIso);
        if (!evs.length) {
            container.innerHTML = `<div class="text-center py-5 text-muted">
                <i class="bi bi-calendar2-check fs-2 d-block mb-2 opacity-50"></i>
                <div>Nenhum compromisso agendado para este dia.</div>
                ${window.SGT_AGENDA_CAN_CREATE ? `<button type="button" class="btn btn-primary btn-sm mt-3" onclick="SGTAgenda.newOnDate('${dIso}')">Agendar neste dia</button>` : ''}
            </div>`;
            return;
        }
        let html = '<div class="list-group">';
        evs.forEach(ev => {
            const idx = cachedEvents.indexOf(ev);
            html += `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" onclick="SGTAgenda.showDetail(${idx})">
                <div>
                    <span class="badge me-2" style="background:${SGT.esc(ev.cor)};">${SGT.esc(ev.tipo_label)}</span>
                    <strong>${SGT.esc(ev.hora_inicio)}${ev.hora_fim ? ' - ' + SGT.esc(ev.hora_fim) : ''}</strong> · ${SGT.esc(ev.titulo)}
                    <div class="small text-muted mt-1">${SGT.esc(ev.bairro_nome || '')} ${ev.local_texto ? '· ' + SGT.esc(ev.local_texto) : ''} ${ev.responsavel ? '· Resp: ' + SGT.esc(ev.responsavel) : ''}</div>
                </div>
                <span class="badge bg-light text-dark text-capitalize">${SGT.esc(ev.status)}</span>
            </button>`;
        });
        html += '</div>';
        container.innerHTML = html;
    }

    function showDetail(index) {
        const ev = cachedEvents[index];
        if (!ev) return;
        const body = document.getElementById('agendaDetailBody');
        const title = document.getElementById('agendaDetailTitle');
        const footer = document.getElementById('agendaDetailFooter');

        title.textContent = ev.titulo;
        body.innerHTML = `
            <div class="mb-2"><span class="badge" style="background:${SGT.esc(ev.cor)};">${SGT.esc(ev.tipo_label)}</span> <span class="badge bg-light text-dark text-capitalize">${SGT.esc(ev.status)}</span></div>
            <div class="small mb-2"><strong>Data:</strong> ${ev.data_inicio.split('-').reverse().join('/')} ${ev.hora_inicio ? 'às ' + SGT.esc(ev.hora_inicio) : ''}${ev.hora_fim ? ' até ' + SGT.esc(ev.hora_fim) : ''}</div>
            ${ev.bairro_nome ? `<div class="small mb-1"><strong>Bairro:</strong> ${SGT.esc(ev.bairro_nome)}${ev.localidade_nome ? ' · ' + SGT.esc(ev.localidade_nome) : ''}</div>` : ''}
            ${ev.local_texto ? `<div class="small mb-1"><strong>Local:</strong> ${SGT.esc(ev.local_texto)}</div>` : ''}
            ${ev.responsavel ? `<div class="small mb-2"><strong>Responsável:</strong> ${SGT.esc(ev.responsavel)}</div>` : ''}
            ${ev.descricao ? `<div class="bg-light rounded-3 p-2 small mt-2">${SGT.esc(ev.descricao)}</div>` : ''}
        `;

        let footHtml = '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Fechar</button>';
        if (ev.origem === 'agenda' && window.SGT_AGENDA_CAN_EDIT) {
            footHtml += `<a href="${SGT.baseUrl}/admin/agenda.php?editar=${ev.id}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i>Editar</a>`;
        }
        if (ev.origem === 'agenda' && window.SGT_AGENDA_CAN_DELETE) {
            footHtml += `<form method="post" class="d-inline" onsubmit="return confirm('Excluir este compromisso da agenda?')">
                <input type="hidden" name="_csrf" value="${SGT.esc(SGT.csrfToken)}">
                <input type="hidden" name="acao" value="excluir">
                <input type="hidden" name="id" value="${ev.id}">
                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Excluir</button>
            </form>`;
        }
        if (ev.origem === 'visita') {
            footHtml += `<a href="${SGT.baseUrl}/admin/visitas.php?editar=${ev.id}" class="btn btn-teal btn-sm">Abrir em Visitas</a>`;
        }
        footer.innerHTML = footHtml;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAgendaDetail')).show();
    }

    function newOnDate(dateIso) {
        const dtIni = document.getElementById('agDataIni');
        const dtFim = document.getElementById('agDataFim');
        if (dtIni) dtIni.value = dateIso;
        if (dtFim) dtFim.value = dateIso;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAgenda')).show();
    }

    // Controles de navegação e visão
    document.querySelectorAll('[data-agenda-view]').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('[data-agenda-view]').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            viewMode = this.dataset.agendaView;
            fetchAndRender();
        });
    });

    document.getElementById('btnAgendaPrev')?.addEventListener('click', function () {
        if (viewMode === 'month') currentDate.setMonth(currentDate.getMonth() - 1);
        else if (viewMode === 'week') currentDate.setDate(currentDate.getDate() - 7);
        else currentDate.setDate(currentDate.getDate() - 1);
        fetchAndRender();
    });
    document.getElementById('btnAgendaNext')?.addEventListener('click', function () {
        if (viewMode === 'month') currentDate.setMonth(currentDate.getMonth() + 1);
        else if (viewMode === 'week') currentDate.setDate(currentDate.getDate() + 7);
        else currentDate.setDate(currentDate.getDate() + 1);
        fetchAndRender();
    });
    document.getElementById('btnAgendaHoje')?.addEventListener('click', function () {
        currentDate = new Date();
        fetchAndRender();
    });
    document.getElementById('agendaFiltroTipo')?.addEventListener('change', fetchAndRender);

    window.SGTAgenda = { showDetail, newOnDate, reload: fetchAndRender };
    fetchAndRender();
})();
