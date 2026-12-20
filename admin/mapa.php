<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('mapa', 'ver');

$pdo = db();
$bairros = $pdo->query('SELECT id, nome, regiao_administrativa FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$categorias = $pdo->query('SELECT id, nome, cor_hex FROM demanda_categorias WHERE ativo = 1 ORDER BY ordem ASC')->fetchAll();
$usuarios = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

$pageTitle = 'Mapa Territorial';
$activeMenu = 'mapa';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">'
    . '<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" crossorigin="">'
    . '<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" crossorigin="">';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>'
    . '<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" crossorigin=""></script>'
    . '<script>window.SGT_MAP_PERMS = ' . json_encode([
        'localidades' => has_permission('localidades', 'criar'),
        'visitas'     => has_permission('visitas', 'criar'),
        'demandas'    => has_permission('demandas', 'criar'),
    ]) . ';</script>'
    . '<script src="' . e(url('assets/js/mapa.js')) . '"></script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Mapa Territorial Interativo — <?= e(get_config('municipio_nome', 'Vitória')) ?>/<?= e(get_config('municipio_uf', 'ES')) ?></h2>
        <p class="text-muted small mb-0">Clique em qualquer ponto do mapa para cadastrar localidade, registrar visita ou abrir demanda com coordenadas automáticas.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (has_permission('mapa', 'criar')): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalGeojson">
                <i class="bi bi-layers me-1"></i>Importar GeoJSON
            </button>
        <?php endif; ?>
        <?php if (has_permission('localidades', 'ver')): ?>
            <a href="<?= e(url('admin/localidades.php')) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-geo-alt me-1"></i>Gerenciar Localidades
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <!-- Painel de Filtros e Camadas -->
    <div class="col-xl-3">
        <div class="sgt-card p-3 mb-3">
            <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-funnel me-1 text-teal"></i>Filtros</h3>
            <form id="formFiltrosMapa">
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Bairro</label>
                    <select id="filtroBairro" class="form-select form-select-sm">
                        <option value="">Todos os bairros</option>
                        <?php foreach ($bairros as $b): ?>
                            <option value="<?= (int)$b['id'] ?>"><?= e($b['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Equipamento / Localidade</label>
                    <select id="filtroTipoLocalidade" class="form-select form-select-sm">
                        <option value="">Todos os equipamentos</option>
                        <?php foreach (localidade_tipos() as $tl): ?>
                            <option value="<?= e($tl) ?>"><?= e($tl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Categoria de demanda</label>
                    <select id="filtroCategoria" class="form-select form-select-sm">
                        <option value="">Todas as categorias</option>
                        <?php foreach ($categorias as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Status da demanda</label>
                    <select id="filtroStatusDemanda" class="form-select form-select-sm">
                        <option value="">Todos os status</option>
                        <?php foreach (demanda_statuses() as $k => $st): ?>
                            <option value="<?= e($k) ?>"><?= e($st['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">De</label>
                        <input type="date" id="filtroDataInicio" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Até</label>
                        <input type="date" id="filtroDataFim" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search me-1"></i>Filtrar</button>
                    <button type="button" id="btnLimparFiltrosMapa" class="btn btn-outline-secondary btn-sm">Limpar</button>
                </div>
            </form>
        </div>

        <div class="sgt-card p-3 mb-3">
            <h3 class="h6 fw-bold text-navy mb-2"><i class="bi bi-layers me-1 text-teal"></i>Camadas Visíveis</h3>
            <div class="form-check d-flex justify-content-between align-items-center mb-1">
                <div><input class="form-check-input" type="checkbox" id="toggleBairros" checked><label class="form-check-label small" for="toggleBairros">Bairros (centróides)</label></div>
                <span class="badge bg-light text-dark" id="cntBairros">0</span>
            </div>
            <div class="form-check d-flex justify-content-between align-items-center mb-1">
                <div><input class="form-check-input" type="checkbox" id="toggleLocalidades" checked><label class="form-check-label small" for="toggleLocalidades">Localidades</label></div>
                <span class="badge bg-light text-dark" id="cntLocalidades">0</span>
            </div>
            <div class="form-check d-flex justify-content-between align-items-center mb-1">
                <div><input class="form-check-input" type="checkbox" id="toggleVisitas" checked><label class="form-check-label small" for="toggleVisitas">Visitas</label></div>
                <span class="badge bg-light text-dark" id="cntVisitas">0</span>
            </div>
            <div class="form-check d-flex justify-content-between align-items-center mb-1">
                <div><input class="form-check-input" type="checkbox" id="toggleEventos" checked><label class="form-check-label small" for="toggleEventos">Reuniões e eventos</label></div>
                <span class="badge bg-light text-dark" id="cntEventos">0</span>
            </div>
            <div class="form-check d-flex justify-content-between align-items-center mb-1">
                <div><input class="form-check-input" type="checkbox" id="toggleDemandas" checked><label class="form-check-label small" for="toggleDemandas">Demandas por categoria</label></div>
                <span class="badge bg-light text-dark" id="cntDemandas">0</span>
            </div>
            <div class="form-check d-flex justify-content-between align-items-center border-top pt-2 mt-2">
                <div><input class="form-check-input" type="checkbox" id="toggleRegioes" checked><label class="form-check-label small fw-semibold text-navy" for="toggleRegioes">Regiões de Vitória (Intensidade)</label></div>
                <span class="badge badge-soft-teal">9</span>
            </div>
            <div class="small text-muted mt-1" style="font-size:0.72rem;">
                Intensidade: <span style="color:#94A3B8;">■</span> 0 · <span style="color:#38BDF8;">■</span> 1–5 · <span style="color:#0D9488;">■</span> 6–15 · <span style="color:#0F2942;">■</span> 16+
            </div>
            <div class="border-top pt-2 mt-2 small text-muted" style="font-size:0.72rem;">
                <strong>Equipamentos PMV:</strong>
                <span style="color:#DC2626;">●</span> Saúde ·
                <span style="color:#1D4ED8;">●</span> EMEF ·
                <span style="color:#0284C7;">●</span> CMEI ·
                <span style="color:#16A34A;">●</span> Praça/Parque ·
                <span style="color:#EA580C;">●</span> Esporte ·
                <span style="color:#BE185D;">●</span> Assist. Social
            </div>
        </div>

        <div class="sgt-card p-3">
            <h3 class="h6 fw-bold text-navy mb-2"><i class="bi bi-filetype-json me-1 text-teal"></i>Camadas GeoJSON</h3>
            <div id="geojsonLayerList" class="small text-muted">Carregando...</div>
        </div>
    </div>

    <!-- Container do Mapa -->
    <div class="col-xl-9">
        <div class="sgt-card p-2">
            <div id="mapaTerritorial"></div>
        </div>
    </div>
</div>

<!-- Offcanvas Histórico da Localidade -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasHistoricoLocalidade" aria-labelledby="historicoLocalidadeLabel">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold text-navy" id="historicoLocalidadeLabel">Histórico da Localidade</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
    </div>
    <div class="offcanvas-body" id="historicoLocalidadeBody"></div>
</div>

<!-- Modal Cadastro Rápido: Localidade -->
<?php if (has_permission('localidades', 'criar')): ?>
<div class="modal fade" id="modalQuickLocalidade" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="formQuickLocalidade">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy">Cadastrar Localidade no Ponto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="ajax-feedback"></div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Bairro *</label>
                    <select name="bairro_id" class="form-select" required>
                        <option value="">Selecione o bairro</option>
                        <?php foreach ($bairros as $b): ?>
                            <option value="<?= (int)$b['id'] ?>"><?= e($b['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nome da localidade *</label>
                    <input type="text" name="nome" class="form-control" required placeholder="Ex: UBS, Escola, Praça, Associação...">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tipo *</label>
                        <select name="tipo" class="form-select">
                            <?php foreach (localidade_tipos() as $t): ?>
                                <option value="<?= e($t) ?>"><?= e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Endereço</label>
                        <input type="text" name="endereco" class="form-control">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Latitude</label>
                        <input type="text" name="latitude" id="qLocLat" class="form-control" readonly>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Longitude</label>
                        <input type="text" name="longitude" id="qLocLng" class="form-control" readonly>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold">Observações</label>
                    <textarea name="observacoes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-teal">Salvar Localidade</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Cadastro Rápido: Visita -->
<?php if (has_permission('visitas', 'criar')): ?>
<div class="modal fade" id="modalQuickVisita" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="formQuickVisita">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy">Registrar Visita / Atividade no Ponto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="ajax-feedback"></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Data *</label>
                        <input type="date" name="data_visita" class="form-control" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Horário *</label>
                        <input type="time" name="horario" class="form-control" required value="<?= date('H:i') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <option value="realizada">Realizada</option>
                            <option value="agendada">Agendada</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Bairro *</label>
                        <select name="bairro_id" id="qVisBairro" class="form-select" required>
                            <option value="">Selecione</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Localidade</label>
                        <select name="localidade_id" id="qVisLocalidade" class="form-select" data-empty-label="Opcional">
                            <option value="">Opcional</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tipo de atividade *</label>
                        <select name="tipo_atividade" class="form-select" required>
                            <?php foreach (visita_tipos_atividade() as $t): ?>
                                <option value="<?= e($t) ?>"><?= e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Responsável *</label>
                        <select name="responsavel_id" class="form-select" required>
                            <?php foreach ($usuarios as $u): ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === (int)$user['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Latitude</label>
                        <input type="text" name="latitude" id="qVisLat" class="form-control" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Longitude</label>
                        <input type="text" name="longitude" id="qVisLng" class="form-control" readonly>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Descrição *</label>
                        <textarea name="descricao" class="form-control" rows="2" required></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Observações</label>
                        <textarea name="observacoes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-teal">Registrar Visita</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Cadastro Rápido: Demanda -->
<?php if (has_permission('demandas', 'criar')): ?>
<div class="modal fade" id="modalQuickDemanda" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="formQuickDemanda">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy">Registrar Demanda Comunitária no Ponto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="ajax-feedback"></div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Título *</label>
                        <input type="text" name="titulo" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Data *</label>
                        <input type="date" name="data_registro" class="form-control" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Categoria *</label>
                        <select name="categoria_id" class="form-select" required>
                            <option value="">Selecione</option>
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= e($c['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bairro *</label>
                        <select name="bairro_id" id="qDemBairro" class="form-select" required>
                            <option value="">Selecione</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Localidade</label>
                        <select name="localidade_id" id="qDemLocalidade" class="form-select" data-empty-label="Opcional">
                            <option value="">Opcional</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Latitude</label>
                        <input type="text" name="latitude" id="qDemLat" class="form-control" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Longitude</label>
                        <input type="text" name="longitude" id="qDemLng" class="form-control" readonly>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Descrição detalhada *</label>
                        <textarea name="descricao" class="form-control" rows="3" required></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Cadastrar Demanda</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Importação GeoJSON -->
<?php if (has_permission('mapa', 'criar')): ?>
<div class="modal fade" id="modalGeojson" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="formUploadGeojson" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy">Importar Camada GeoJSON</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="ajax-feedback"></div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nome da camada *</label>
                    <input type="text" name="nome" class="form-control" required placeholder="Ex: Limite oficial de bairros — Vitória/ES">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Descrição</label>
                    <input type="text" name="descricao" class="form-control" placeholder="Fonte ou ano de referência">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Arquivo (.geojson ou .json, máx. 5 MB) *</label>
                    <input type="file" name="arquivo" class="form-control" accept=".geojson,.json,application/geo+json,application/json" required>
                </div>
                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Cor borda</label>
                        <input type="color" name="cor_borda" class="form-control form-control-color w-100" value="#0F2942">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Preenchimento</label>
                        <input type="color" name="cor_preenchimento" class="form-control form-control-color w-100" value="#0D7C66">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Opacidade</label>
                        <input type="number" name="opacidade" class="form-control" step="0.05" min="0.05" max="0.95" value="0.25">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-1"></i>Importar Camada</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
