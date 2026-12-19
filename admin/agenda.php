<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('agenda', 'ver');
$pdo = db();
$tiposAgenda = agenda_tipos();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('agenda', $id > 0 ? 'editar' : 'criar');

        $titulo  = trim((string)($_POST['titulo'] ?? ''));
        $tipo    = (string)($_POST['tipo'] ?? 'atividade');
        if (!array_key_exists($tipo, $tiposAgenda)) {
            $tipo = 'atividade';
        }
        $dataIni = sanitize_date($_POST['data_inicio'] ?? null);
        $horaIni = sanitize_time($_POST['hora_inicio'] ?? null);
        $dataFim = sanitize_date($_POST['data_fim'] ?? null) ?? $dataIni;
        $horaFim = sanitize_time($_POST['hora_fim'] ?? null);
        $bairroId = !empty($_POST['bairro_id']) ? (int)$_POST['bairro_id'] : null;
        $locId    = !empty($_POST['localidade_id']) ? (int)$_POST['localidade_id'] : null;
        $localTxt = trim((string)($_POST['local_texto'] ?? ''));
        $lat      = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
        $lng      = sanitize_coord($_POST['longitude'] ?? null, -180, 180);
        $respId   = !empty($_POST['responsavel_id']) ? (int)$_POST['responsavel_id'] : (int)$user['id'];
        $status   = (string)($_POST['status'] ?? 'agendado');
        if (!in_array($status, ['agendado', 'confirmado', 'realizado', 'cancelado'], true)) {
            $status = 'agendado';
        }
        $desc = trim((string)($_POST['descricao'] ?? ''));

        if ($titulo === '' || !$dataIni || !$horaIni) {
            flash_set('danger', 'Informe título, data e horário de início.');
            redirect('admin/agenda.php');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE agenda_eventos SET titulo=:tit, tipo=:tipo, data_inicio=:di, hora_inicio=:hi, data_fim=:df, hora_fim=:hf,
                 bairro_id=:bid, localidade_id=:lid, local_texto=:lt, latitude=:lat, longitude=:lng, responsavel_id=:rid, status=:st, descricao=:desc
                 WHERE id=:id'
            );
            $stmt->execute([
                ':tit' => $titulo, ':tipo' => $tipo, ':di' => $dataIni, ':hi' => $horaIni, ':df' => $dataFim, ':hf' => $horaFim,
                ':bid' => $bairroId, ':lid' => $locId, ':lt' => $localTxt ?: null, ':lat' => $lat, ':lng' => $lng,
                ':rid' => $respId, ':st' => $status, ':desc' => $desc ?: null, ':id' => $id,
            ]);
            audit_log('agenda', 'editar', $id, "Evento '{$titulo}' atualizado");
            flash_set('success', 'Compromisso atualizado com sucesso.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO agenda_eventos (titulo, tipo, data_inicio, hora_inicio, data_fim, hora_fim, bairro_id, localidade_id, local_texto, latitude, longitude, responsavel_id, status, descricao, criado_por)
                 VALUES (:tit, :tipo, :di, :hi, :df, :hf, :bid, :lid, :lt, :lat, :lng, :rid, :st, :desc, :uid)'
            );
            $stmt->execute([
                ':tit' => $titulo, ':tipo' => $tipo, ':di' => $dataIni, ':hi' => $horaIni, ':df' => $dataFim, ':hf' => $horaFim,
                ':bid' => $bairroId, ':lid' => $locId, ':lt' => $localTxt ?: null, ':lat' => $lat, ':lng' => $lng,
                ':rid' => $respId, ':st' => $status, ':desc' => $desc ?: null, ':uid' => (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('agenda', 'criar', $newId, "Evento '{$titulo}' ({$tipo}) agendado para {$dataIni}");
            flash_set('success', 'Compromisso adicionado à agenda.');
        }
        redirect('admin/agenda.php');
    }

    if ($acao === 'excluir') {
        require_permission('agenda', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM agenda_eventos WHERE id = :id')->execute([':id' => $id]);
        audit_log('agenda', 'excluir', $id, "Compromisso #{$id} excluído");
        flash_set('success', 'Compromisso removido da agenda.');
        redirect('admin/agenda.php');
    }
}

$bairros = $pdo->query('SELECT id, nome FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$usuarios = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$tipoPre = trim((string)($_GET['tipo'] ?? ''));

$editEv = null;
if (!empty($_GET['editar']) && has_permission('agenda', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM agenda_eventos WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editEv = $stE->fetch() ?: null;
}

$pageTitle = 'Agenda';
$activeMenu = 'agenda';
$extraScripts = '<script>
    window.SGT_AGENDA_CAN_CREATE = ' . json_encode(has_permission('agenda', 'criar')) . ';
    window.SGT_AGENDA_CAN_EDIT   = ' . json_encode(has_permission('agenda', 'editar')) . ';
    window.SGT_AGENDA_CAN_DELETE = ' . json_encode(has_permission('agenda', 'excluir')) . ';
    SGT.bindBairroLocalidade("agBairro", "agLocalidade", ' . json_encode($editEv['localidade_id'] ?? null) . ');
    ' . ($editEv ? 'bootstrap.Modal.getOrCreateInstance(document.getElementById("modalAgenda")).show();' : '') . '
</script><script src="' . e(url('assets/js/agenda.js')) . '"></script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Agenda Institucional</h2>
        <p class="text-muted small mb-0">Calendário mensal, semanal e diário para visitas, reuniões, eventos, atividades e compromissos.</p>
    </div>
    <?php if (has_permission('agenda', 'criar')): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAgenda">
            <i class="bi bi-plus-lg me-1"></i>Novo Compromisso
        </button>
    <?php endif; ?>
</div>

<div class="sgt-card p-3">
    <!-- Barra de Controles do Calendário -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <div class="btn-group btn-group-sm">
                <button type="button" id="btnAgendaPrev" class="btn btn-outline-secondary"><i class="bi bi-chevron-left"></i></button>
                <button type="button" id="btnAgendaHoje" class="btn btn-outline-secondary">Hoje</button>
                <button type="button" id="btnAgendaNext" class="btn btn-outline-secondary"><i class="bi bi-chevron-right"></i></button>
            </div>
            <h3 class="h6 fw-bold text-navy mb-0 ms-1 text-capitalize" id="agendaPeriodoTitulo">Carregando...</h3>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <select id="agendaFiltroTipo" class="form-select form-select-sm" style="width: auto;">
                <option value="">Todos os tipos</option>
                <?php foreach ($tiposAgenda as $k => $tm): ?>
                    <option value="<?= e($k) ?>" <?= $tipoPre === $k ? 'selected' : '' ?>><?= e($tm['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-outline-primary active" data-agenda-view="month">Mensal</button>
                <button type="button" class="btn btn-outline-primary" data-agenda-view="week">Semanal</button>
                <button type="button" class="btn btn-outline-primary" data-agenda-view="day">Diário</button>
            </div>
        </div>
    </div>

    <!-- Legenda -->
    <div class="d-flex flex-wrap gap-2 mb-3 small">
        <?php foreach ($tiposAgenda as $k => $tm): ?>
            <span class="d-inline-flex align-items-center gap-1">
                <span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:<?= e($tm['color']) ?>;"></span>
                <?= e($tm['label']) ?>
            </span>
        <?php endforeach; ?>
    </div>

    <div id="agendaCalendarView"></div>
</div>

<!-- Modal Detalhes do Compromisso -->
<div class="modal fade" id="modalAgendaDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy" id="agendaDetailTitle">Compromisso</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="agendaDetailBody"></div>
            <div class="modal-footer" id="agendaDetailFooter"></div>
        </div>
    </div>
</div>

<!-- Modal Cadastro / Edição -->
<?php if (has_permission('agenda', 'criar') || has_permission('agenda', 'editar')): ?>
<div class="modal fade" id="modalAgenda" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editEv['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editEv ? 'Editar Compromisso' : 'Novo Compromisso na Agenda' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Título *</label>
                        <input type="text" name="titulo" class="form-control" required value="<?= e($editEv['titulo'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Tipo *</label>
                        <select name="tipo" class="form-select" required>
                            <?php foreach ($tiposAgenda as $k => $tm): ?>
                                <option value="<?= e($k) ?>" <?= ($editEv['tipo'] ?? 'reuniao') === $k ? 'selected' : '' ?>><?= e($tm['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Data início *</label>
                        <input type="date" name="data_inicio" id="agDataIni" class="form-control" required value="<?= e($editEv['data_inicio'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Hora início *</label>
                        <input type="time" name="hora_inicio" class="form-control" required value="<?= e(isset($editEv['hora_inicio']) ? substr((string)$editEv['hora_inicio'], 0, 5) : '09:00') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Data fim</label>
                        <input type="date" name="data_fim" id="agDataFim" class="form-control" value="<?= e($editEv['data_fim'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Hora fim</label>
                        <input type="time" name="hora_fim" class="form-control" value="<?= e(isset($editEv['hora_fim']) ? substr((string)$editEv['hora_fim'], 0, 5) : '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bairro</label>
                        <select name="bairro_id" id="agBairro" class="form-select">
                            <option value="">Opcional</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)($editEv['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Localidade</label>
                        <select name="localidade_id" id="agLocalidade" class="form-select" data-empty-label="Opcional" data-selected="<?= e($editEv['localidade_id'] ?? '') ?>">
                            <option value="">Opcional</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <?php foreach (['agendado' => 'Agendado', 'confirmado' => 'Confirmado', 'realizado' => 'Realizado', 'cancelado' => 'Cancelado'] as $sk => $sl): ?>
                                <option value="<?= $sk ?>" <?= ($editEv['status'] ?? 'agendado') === $sk ? 'selected' : '' ?>><?= $sl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Local / Endereço</label>
                        <input type="text" name="local_texto" class="form-control" value="<?= e($editEv['local_texto'] ?? '') ?>" placeholder="Sala, auditório ou endereço">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Responsável</label>
                        <select name="responsavel_id" class="form-select">
                            <?php foreach ($usuarios as $u): ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)($editEv['responsavel_id'] ?? $user['id']) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Latitude (opcional p/ mapa)</label>
                        <input type="text" name="latitude" class="form-control" value="<?= e($editEv['latitude'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Longitude (opcional p/ mapa)</label>
                        <input type="text" name="longitude" class="form-control" value="<?= e($editEv['longitude'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Pauta / Descrição</label>
                        <textarea name="descricao" class="form-control" rows="3"><?= e($editEv['descricao'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/agenda.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar na Agenda</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
