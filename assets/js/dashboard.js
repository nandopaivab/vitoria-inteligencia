/**
 * Gráficos do Dashboard principal (Chart.js).
 */
(function () {
    'use strict';

    const dataEl = document.getElementById('dashboardChartData');
    if (!dataEl || typeof Chart === 'undefined') return;

    const payload = JSON.parse(dataEl.textContent || '{}');

    // 1. Evolução Mensal (Visitas vs Demandas)
    const ctxEvol = document.getElementById('chartEvolucaoMensal');
    if (ctxEvol && payload.evolucao) {
        new Chart(ctxEvol, {
            type: 'line',
            data: {
                labels: payload.evolucao.labels || [],
                datasets: [
                    {
                        label: 'Visitas realizadas',
                        data: payload.evolucao.visitas || [],
                        borderColor: '#0D7C66',
                        backgroundColor: 'rgba(13, 124, 102, 0.12)',
                        tension: 0.3,
                        fill: true,
                        borderWidth: 2.5,
                        pointRadius: 4
                    },
                    {
                        label: 'Demandas registradas',
                        data: payload.evolucao.demandas || [],
                        borderColor: '#0F2942',
                        backgroundColor: 'rgba(15, 41, 66, 0.08)',
                        tension: 0.3,
                        fill: true,
                        borderWidth: 2.5,
                        pointRadius: 4
                    },
                    {
                        label: 'Demandas concluídas',
                        data: payload.evolucao.concluidas || [],
                        borderColor: '#16A34A',
                        borderDash: [5, 4],
                        backgroundColor: 'transparent',
                        tension: 0.3,
                        fill: false,
                        borderWidth: 2,
                        pointRadius: 3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom' }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });
    }

    // 2. Distribuição Territorial por Bairro
    const ctxTerr = document.getElementById('chartDistribuicaoTerritorial');
    if (ctxTerr && payload.territorial) {
        new Chart(ctxTerr, {
            type: 'bar',
            data: {
                labels: payload.territorial.labels || [],
                datasets: [
                    {
                        label: 'Visitas',
                        data: payload.territorial.visitas || [],
                        backgroundColor: '#0D7C66',
                        borderRadius: 6
                    },
                    {
                        label: 'Demandas',
                        data: payload.territorial.demandas || [],
                        backgroundColor: '#0F2942',
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: { position: 'bottom' }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });
    }

    // 3. Demandas por Status
    const ctxStatus = document.getElementById('chartDemandasStatus');
    if (ctxStatus && payload.status) {
        const total = (payload.status.valores || []).reduce((a, b) => a + b, 0);
        new Chart(ctxStatus, {
            type: 'doughnut',
            data: {
                labels: total > 0 ? payload.status.labels : ['Sem demandas cadastradas'],
                datasets: [{
                    data: total > 0 ? payload.status.valores : [1],
                    backgroundColor: total > 0 ? payload.status.cores : ['#E2E8F0'],
                    borderWidth: 2,
                    borderColor: '#FFFFFF'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }
})();
