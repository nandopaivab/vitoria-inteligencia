<?php
declare(strict_types=1);

/**
 * Módulo de Comunicação & Calendário Editorial (Redes Sociais integradas ao território).
 * Conecta visitas, demandas comunitárias e propostas reais a uma linha de produção editorial.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('comunicacao', 'ver');
$pdo = db();

$redes = redes_sociais_meta();
$pilares = comunicacao_pilares();
$formatos = comunicacao_formatos();
$statuses = comunicacao_statuses();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('comunicacao', $id > 0 ? 'editar' : 'criar');

        $titulo   = trim((string)($_POST['titulo'] ?? ''));
        $rede     = (string)($_POST['rede_social'] ?? 'instagram');
        if (!array_key_exists($rede, $redes)) {
            $rede = 'instagram';
        }
        $formato  = trim((string)($_POST['formato'] ?? $formatos[0]));
        $pilar    = trim((string)($_POST['pilar'] ?? $pilares[0]));
        $bairroId = !empty($_POST['bairro_id']) ? (int)$_POST['bairro_id'] : null;
        $visitaId = !empty($_POST['visita_id']) ? (int)$_POST['visita_id'] : null;
        $demId    = !empty($_POST['demanda_id']) ? (int)$_POST['demanda_id'] : null;
        $propId   = !empty($_POST['proposta_id']) ? (int)$_POST['proposta_id'] : null;
        $gancho   = trim((string)($_POST['gancho'] ?? ''));
        $roteiro  = trim((string)($_POST['roteiro'] ?? ''));
        $legenda  = trim((string)($_POST['legenda'] ?? ''));
        $hashtags = trim((string)($_POST['hashtags'] ?? ''));
        $status   = (string)($_POST['status'] ?? 'ideia');
        if (!array_key_exists($status, $statuses)) {
            $status = 'ideia';
        }
        $dataPub  = sanitize_date($_POST['data_publicacao'] ?? null);
        $horaPub  = sanitize_time($_POST['hora_publicacao'] ?? null);
        $linkPub  = trim((string)($_POST['link_publicacao'] ?? ''));
        if ($linkPub !== '' && !preg_match('#^https?://#i', $linkPub)) {
            $linkPub = 'https://' . $linkPub;
        }
        $alcance  = max(0, (int)($_POST['alcance'] ?? 0));
        $curtidas = max(0, (int)($_POST['curtidas'] ?? 0));
        $coment   = max(0, (int)($_POST['comentarios'] ?? 0));
        $compart  = max(0, (int)($_POST['compartilhamentos'] ?? 0));
        $respId   = !empty($_POST['responsavel_id']) ? (int)$_POST['responsavel_id'] : (int)$user['id'];

        if ($titulo === '') {
            flash_set('danger', 'Informe o título da pauta editorial.');
            redirect('admin/comunicacao.php');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE comunicacao_pautas
                 SET titulo=:tit, rede_social=:rede, formato=:fmt, pilar=:pil, bairro_id=:bid,
                     visita_id=:vid, demanda_id=:did, proposta_id=:pid, gancho=:gan, roteiro=:rot,
                     legenda=:leg, hashtags=:hash, status=:st, data_publicacao=:dp, hora_publicacao=:hp,
                     link_publicacao=:lnk, alcance=:alc, curtidas=:cur, comentarios=:com, compartilhamentos=:cmp,
                     responsavel_id=:rid
                 WHERE id=:id'
            );
            $stmt->execute([
                ':tit' => $titulo, ':rede' => $rede, ':fmt' => $formato, ':pil' => $pilar, ':bid' => $bairroId,
                ':vid' => $visitaId, ':did' => $demId, ':pid' => $propId, ':gan' => $gancho ?: null,
                ':rot' => $roteiro ?: null, ':leg' => $legenda ?: null, ':hash' => $hashtags ?: null,
                ':st' => $status, ':dp' => $dataPub, ':hp' => $horaPub, ':lnk' => $linkPub ?: null,
                ':alc' => $alcance, ':cur' => $curtidas, ':com' => $coment, ':cmp' => $compart,
                ':rid' => $respId, ':id' => $id,
            ]);
            audit_log('comunicacao', 'editar_pauta', $id, "Pauta '{$titulo}' atualizada ({$status})");
            flash_set('success', 'Pauta editorial atualizada com sucesso.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO comunicacao_pautas
                 (titulo, rede_social, formato, pilar, bairro_id, visita_id, demanda_id, proposta_id,
                  gancho, roteiro, legenda, hashtags, status, data_publicacao, hora_publicacao,
                  link_publicacao, alcance, curtidas, comentarios, compartilhamentos, responsavel_id, criado_por)
                 VALUES (:tit, :rede, :fmt, :pil, :bid, :vid, :did, :pid, :gan, :rot, :leg, :hash,
                         :st, :dp, :hp, :lnk, :alc, :cur, :com, :cmp, :rid, :uid)'
            );
            $stmt->execute([
                ':tit' => $titulo, ':rede' => $rede, ':fmt' => $formato, ':pil' => $pilar, ':bid' => $bairroId,
                ':vid' => $visitaId, ':did' => $demId, ':pid' => $propId, ':gan' => $gancho ?: null,
                ':rot' => $roteiro ?: null, ':leg' => $legenda ?: null, ':hash' => $hashtags ?: null,
                ':st' => $status, ':dp' => $dataPub, ':hp' => $horaPub, ':lnk' => $linkPub ?: null,
                ':alc' => $alcance, ':cur' => $curtidas, ':com' => $coment, ':cmp' => $compart,
                ':rid' => $respId, ':uid' => (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('comunicacao', 'criar_pauta', $newId, "Pauta '{$titulo}' criada ({$rede})");
            flash_set('success', 'Pauta editorial criada com sucesso.');
        }
        redirect('admin/comunicacao.php');
    }

    if ($acao === 'excluir') {
        require_permission('comunicacao', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM comunicacao_pautas WHERE id = :id')->execute([':id' => $id]);
        audit_log('comunicacao', 'excluir_pauta', $id, "Pauta #{$id} excluída");
        flash_set('success', 'Pauta editorial removida.');
        redirect('admin/comunicacao.php');
    }
}

// Filtros
$busca        = trim((string)($_GET['q'] ?? ''));
$redeFiltro   = trim((string)($_GET['rede'] ?? ''));
$statusFiltro = trim((string)($_GET['status'] ?? ''));
$bairroFiltro = (int)($_GET['bairro_id'] ?? 0);

$where = ['1=1'];
$params = [];
if ($busca !== '') {
    $where[] = '(p.titulo LIKE :q OR p.gancho LIKE :q2 OR p.legenda LIKE :q3)';
    $params[':q'] = '%' . $busca . '%';
    $params[':q2'] = '%' . $busca . '%';
    $params[':q3'] = '%' . $busca . '%';
}
if ($redeFiltro !== '' && array_key_exists($redeFiltro, $redes)) {
    $where[] = 'p.rede_social = :rede';
    $params[':rede'] = $redeFiltro;
}
if ($statusFiltro !== '' && array_key_exists($statusFiltro, $statuses)) {
    $where[] = 'p.status = :st';
    $params[':st'] = $statusFiltro;
}
if ($bairroFiltro > 0) {
    $where[] = 'p.bairro_id = :bid';
    $params[':bid'] = $bairroFiltro;
}

$stmt = $pdo->prepare(
    'SELECT p.*, b.nome AS bairro_nome, u.nome AS responsavel_nome,
            d.identificador AS demanda_ident, pr.codigo AS proposta_codigo
     FROM comunicacao_pautas p
     LEFT JOIN bairros b ON b.id = p.bairro_id
     LEFT JOIN usuarios u ON u.id = p.responsavel_id
     LEFT JOIN demandas d ON d.id = p.demanda_id
     LEFT JOIN propostas pr ON pr.id = p.proposta_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY COALESCE(p.data_publicacao, DATE(p.criado_em)) DESC, p.id DESC'
);
$stmt->execute($params);
$pautas = $stmt->fetchAll();

// Indicadores reais
$kpiCom = [
    'total'      => (int)$pdo->query('SELECT COUNT(*) FROM comunicacao_pautas')->fetchColumn(),
    'producao'   => (int)$pdo->query("SELECT COUNT(*) FROM comunicacao_pautas WHERE status IN ('ideia','roteiro','gravacao','edicao')")->fetchColumn(),
    'agendadas'  => (int)$pdo->query("SELECT COUNT(*) FROM comunicacao_pautas WHERE status = 'agendado'")->fetchColumn(),
    'publicadas' => (int)$pdo->query("SELECT COUNT(*) FROM comunicacao_pautas WHERE status = 'publicado'")->fetchColumn(),
    'alcance'    => (int)$pdo->query('SELECT COALESCE(SUM(alcance), 0) FROM comunicacao_pautas')->fetchColumn(),
];

// Sugestões reais a partir dos registros do banco (sem dados fictícios)
$visitasSemPauta = $pdo->query(
    'SELECT v.id, v.data_visita, v.tipo_atividade, v.bairro_id, b.nome AS bairro_nome, LEFT(v.descricao, 110) AS resumo
     FROM visitas v
     INNER JOIN bairros b ON b.id = v.bairro_id
     LEFT JOIN comunicacao_pautas cp ON cp.visita_id = v.id
     WHERE cp.id IS NULL
     ORDER BY v.data_visita DESC LIMIT 4'
)->fetchAll();

$demandasSemPauta = $pdo->query(
    'SELECT d.id, d.identificador, d.titulo, d.status, d.bairro_id, b.nome AS bairro_nome, c.nome AS cat_nome
     FROM demandas d
     INNER JOIN bairros b ON b.id = d.bairro_id
     INNER JOIN demanda_categorias c ON c.id = d.categoria_id
     LEFT JOIN comunicacao_pautas cp ON cp.demanda_id = d.id
     WHERE cp.id IS NULL
     ORDER BY d.data_registro DESC LIMIT 4'
)->fetchAll();

$propostasSemPauta = $pdo->query(
    'SELECT pr.id, pr.codigo, pr.titulo, pr.bairro_id, b.nome AS bairro_nome, c.nome AS cat_nome
     FROM propostas pr
     INNER JOIN demanda_categorias c ON c.id = pr.categoria_id
     LEFT JOIN bairros b ON b.id = pr.bairro_id
     LEFT JOIN comunicacao_pautas cp ON cp.proposta_id = pr.id
     WHERE cp.id IS NULL
     ORDER BY pr.id DESC LIMIT 4'
)->fetchAll();

$bairros   = $pdo->query('SELECT id, nome FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$usuarios  = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$visitas   = $pdo->query('SELECT v.id, v.data_visita, v.tipo_atividade, b.nome AS bairro_nome FROM visitas v INNER JOIN bairros b ON b.id = v.bairro_id ORDER BY v.data_visita DESC LIMIT 50')->fetchAll();
$demandas  = $pdo->query('SELECT d.id, d.identificador, d.titulo, b.nome AS bairro_nome FROM demandas d INNER JOIN bairros b ON b.id = d.bairro_id ORDER BY d.id DESC LIMIT 50')->fetchAll();
$propostas = $pdo->query('SELECT id, codigo, titulo FROM propostas ORDER BY id DESC LIMIT 50')->fetchAll();

// Edição ou pré-preenchimento a partir de outro módulo
$editPauta = null;
$openModal = false;
if (!empty($_GET['editar']) && has_permission('comunicacao', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM comunicacao_pautas WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editPauta = $stE->fetch() ?: null;
    $openModal = $editPauta !== null;
} elseif (has_permission('comunicacao', 'criar') && (!empty($_GET['novo']) || !empty($_GET['de_visita']) || !empty($_GET['de_demanda']) || !empty($_GET['de_proposta']) || !empty($_GET['de_bairro']))) {
    $openModal = true;
    $editPauta = ['id' => 0];
    if (!empty($_GET['de_bairro'])) {
        $bid = (int)$_GET['de_bairro'];
        $stB = $pdo->prepare('SELECT id, nome FROM bairros WHERE id = :id LIMIT 1');
        $stB->execute([':id' => $bid]);
        if ($bRow = $stB->fetch()) {
            $editPauta['bairro_id'] = (int)$bRow['id'];
            $editPauta['pilar'] = 'Diagnóstico de Bairro';
            $editPauta['titulo'] = 'Olhar de perto: ' . $bRow['nome'];
            $editPauta['gancho'] = 'Quem mora em ' . $bRow['nome'] . ' conhece bem esse desafio — fomos ouvir de perto.';
            $editPauta['hashtags'] = '#VitoriaES #' . preg_replace('/\s+/', '', (string)$bRow['nome']) . ' #GestaoTerritorial';
        }
    }
    if (!empty($_GET['de_visita'])) {
        $vid = (int)$_GET['de_visita'];
        $stV = $pdo->prepare('SELECT v.*, b.nome AS bairro_nome FROM visitas v INNER JOIN bairros b ON b.id = v.bairro_id WHERE v.id = :id LIMIT 1');
        $stV->execute([':id' => $vid]);
        if ($vRow = $stV->fetch()) {
            $editPauta['visita_id'] = (int)$vRow['id'];
            $editPauta['bairro_id'] = (int)$vRow['bairro_id'];
            $editPauta['pilar'] = 'Diagnóstico de Bairro';
            $editPauta['rede_social'] = 'reels';
            $editPauta['titulo'] = $vRow['tipo_atividade'] . ' em ' . $vRow['bairro_nome'];
            $editPauta['gancho'] = 'Estivemos em ' . $vRow['bairro_nome'] . ' ouvindo moradores de perto.';
            $editPauta['roteiro'] = "1. Gancho no local (" . $vRow['bairro_nome'] . ")\n2. Contexto da visita: " . $vRow['descricao'] . "\n3. Encaminhamento e convite para ouvir mais moradores nos comentários.";
        }
    }
    if (!empty($_GET['de_demanda'])) {
        $did = (int)$_GET['de_demanda'];
        $stD = $pdo->prepare('SELECT d.*, b.nome AS bairro_nome, c.nome AS cat_nome FROM demandas d INNER JOIN bairros b ON b.id = d.bairro_id INNER JOIN demanda_categorias c ON c.id = d.categoria_id WHERE d.id = :id LIMIT 1');
        $stD->execute([':id' => $did]);
        if ($dRow = $stD->fetch()) {
            $editPauta['demanda_id'] = (int)$dRow['id'];
            $editPauta['bairro_id'] = (int)$dRow['bairro_id'];
            $editPauta['pilar'] = 'Prestação de Contas';
            $editPauta['rede_social'] = 'instagram';
            $editPauta['formato'] = 'Carrossel (5-7 slides)';
            $editPauta['titulo'] = 'Acompanhamento ' . $dRow['identificador'] . ': ' . $dRow['titulo'];
            $editPauta['gancho'] = $dRow['cat_nome'] . ' em ' . $dRow['bairro_nome'] . ': o que ouvimos e qual o encaminhamento.';
            $editPauta['roteiro'] = "Slide 1: Capa com o bairro (" . $dRow['bairro_nome'] . ") e tema (" . $dRow['cat_nome'] . ")\nSlide 2: Demanda registrada (" . $dRow['identificador'] . "): " . $dRow['titulo'] . "\nSlide 3: Detalhes observados em campo\nSlide 4: Status atual e próximos passos\nSlide 5: Chamada para participação comunitária.";
        }
    }
    if (!empty($_GET['de_proposta'])) {
        $pid = (int)$_GET['de_proposta'];
        $stP = $pdo->prepare('SELECT pr.*, b.nome AS bairro_nome, c.nome AS cat_nome FROM propostas pr INNER JOIN demanda_categorias c ON c.id = pr.categoria_id LEFT JOIN bairros b ON b.id = pr.bairro_id WHERE pr.id = :id LIMIT 1');
        $stP->execute([':id' => $pid]);
        if ($pRow = $stP->fetch()) {
            $editPauta['proposta_id'] = (int)$pRow['id'];
            $editPauta['bairro_id'] = $pRow['bairro_id'] ? (int)$pRow['bairro_id'] : null;
            $editPauta['pilar'] = 'Proposta Temática';
            $editPauta['rede_social'] = 'instagram';
            $editPauta['formato'] = 'Carrossel (5-7 slides)';
            $editPauta['titulo'] = 'Proposta ' . $pRow['codigo'] . ': ' . $pRow['titulo'];
            $editPauta['gancho'] = 'Como enfrentar o desafio de ' . $pRow['cat_nome'] . ($pRow['bairro_nome'] ? ' em ' . $pRow['bairro_nome'] : ' em Vitória') . '?';
            $editPauta['roteiro'] = "1. Problema identificado: " . $pRow['problema_identificado'] . "\n2. Solução proposta: " . $pRow['proposta_solucao'] . "\n3. Benefício esperado: " . ($pRow['beneficio_esperado'] ?? '');
        }
    }
}

$pageTitle = 'Comunicação e Redes Sociais';
$activeMenu = 'comunicacao';
$extraScripts = $openModal ? '<script>bootstrap.Modal.getOrCreateInstance(document.getElementById("modalPauta")).show();</script>' : '';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Comunicação &amp; Calendário Editorial Territorial</h2>
        <p class="text-muted small mb-0">Transforme visitas, demandas e propostas reais dos bairros em conteúdo estruturado para redes sociais.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#boxGuiaEditorial">
            <i class="bi bi-lightbulb me-1"></i>Guia de Pilares &amp; Regras TSE
        </button>
        <?php if (has_permission('comunicacao', 'criar')): ?>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalPauta">
                <i class="bi bi-plus-lg me-1"></i>Nova Pauta
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Guia Editorial Colapsável -->
<div class="collapse mb-3" id="boxGuiaEditorial">
    <div class="sgt-card p-3 p-md-4 bg-white">
        <div class="row g-3 small">
            <div class="col-md-4">
                <div class="fw-bold text-navy mb-1"><i class="bi bi-1-circle text-teal me-1"></i>Diagnóstico de Bairro (Reels 45–60s)</div>
                <p class="text-muted mb-0">Grave no próprio bairro mostrando um desafio real identificado na visita, com gancho forte nos 3 primeiros segundos e proposta objetiva.</p>
            </div>
            <div class="col-md-4">
                <div class="fw-bold text-navy mb-1"><i class="bi bi-2-circle text-teal me-1"></i>Prestação de Contas (Carrossel)</div>
                <p class="text-muted mb-0">Mostre o protocolo e o avanço de demandas ouvidas na comunidade (*Nova → Encaminhada → Em acompanhamento → Concluída*).</p>
            </div>
            <div class="col-md-4">
                <div class="fw-bold text-navy mb-1"><i class="bi bi-3-circle text-teal me-1"></i>Agenda Aberta + Valorização Local</div>
                <p class="text-muted mb-0">Avise a região da agenda nos Stories com caixinha de escuta e alterne com histórias positivas de esporte, cultura e comércio do bairro.</p>
            </div>
            <div class="col-12 border-top pt-2 text-muted">
                <i class="bi bi-shield-check text-teal me-1"></i>
                <strong>Conformidade TSE / LGPD:</strong> na pré-campanha evite pedido explícito de voto; em impulsionamentos pagos utilize identificação oficial obrigatória; em WhatsApp use apenas canais oficiais ou listas com consentimento explícito (opt-in), sem disparo em massa não autorizado.
            </div>
        </div>
    </div>
</div>

<!-- KPIs -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3 col-xl">
        <div class="kpi-card"><div class="kpi-label">Total de pautas</div><div class="kpi-value mt-1"><?= $kpiCom['total'] ?></div></div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="kpi-card"><div class="kpi-label">Em produção</div><div class="kpi-value mt-1 text-warning"><?= $kpiCom['producao'] ?></div></div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="kpi-card"><div class="kpi-label">Agendadas</div><div class="kpi-value mt-1 text-primary"><?= $kpiCom['agendadas'] ?></div></div>
    </div>
    <div class="col-6 col-md-3 col-xl">
        <div class="kpi-card"><div class="kpi-label">Publicadas</div><div class="kpi-value mt-1 text-success"><?= $kpiCom['publicadas'] ?></div></div>
    </div>
    <div class="col-12 col-xl">
        <div class="kpi-card"><div class="kpi-label">Alcance acumulado</div><div class="kpi-value mt-1 text-teal"><?= number_format($kpiCom['alcance'], 0, ',', '.') ?></div></div>
    </div>
</div>

<!-- Sugestões reais oriundas do território -->
<?php if (has_permission('comunicacao', 'criar') && (!empty($visitasSemPauta) || !empty($demandasSemPauta) || !empty($propostasSemPauta))): ?>
<div class="sgt-card p-3 mb-3">
    <div class="fw-bold text-navy small mb-2"><i class="bi bi-stars text-teal me-1"></i>Sugestões de Pauta Geradas a partir dos Seus Registros Reais</div>
    <div class="row g-2">
        <?php foreach ($visitasSemPauta as $vs): ?>
            <div class="col-md-4">
                <div class="border rounded-3 p-2 bg-light h-100 d-flex flex-column justify-content-between">
                    <div>
                        <span class="badge badge-soft-teal mb-1">Visita · <?= e($vs['bairro_nome']) ?></span>
                        <div class="fw-semibold small"><?= e($vs['tipo_atividade']) ?> (<?= e(format_date($vs['data_visita'])) ?>)</div>
                        <div class="small text-muted text-truncate"><?= e($vs['resumo']) ?></div>
                    </div>
                    <a href="<?= e(url('admin/comunicacao.php?de_visita=' . (int)$vs['id'])) ?>" class="btn btn-sm btn-outline-primary mt-2">
                        <i class="bi bi-plus-circle me-1"></i>Criar Reels desta visita
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
        <?php foreach ($demandasSemPauta as $ds): ?>
            <div class="col-md-4">
                <div class="border rounded-3 p-2 bg-light h-100 d-flex flex-column justify-content-between">
                    <div>
                        <span class="badge badge-soft-primary mb-1">Demanda · <?= e($ds['bairro_nome']) ?></span>
                        <div class="fw-semibold small"><?= e($ds['identificador']) ?> — <?= e($ds['titulo']) ?></div>
                        <div class="small text-muted"><?= e($ds['cat_nome']) ?></div>
                    </div>
                    <a href="<?= e(url('admin/comunicacao.php?de_demanda=' . (int)$ds['id'])) ?>" class="btn btn-sm btn-outline-primary mt-2">
                        <i class="bi bi-plus-circle me-1"></i>Criar Carrossel de retorno
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
        <?php foreach ($propostasSemPauta as $ps): ?>
            <div class="col-md-4">
                <div class="border rounded-3 p-2 bg-light h-100 d-flex flex-column justify-content-between">
                    <div>
                        <span class="badge badge-soft-indigo mb-1">Proposta · <?= e($ps['cat_nome']) ?></span>
                        <div class="fw-semibold small"><?= e($ps['codigo']) ?> — <?= e($ps['titulo']) ?></div>
                        <div class="small text-muted"><?= e($ps['bairro_nome'] ?: 'Vitória/ES') ?></div>
                    </div>
                    <a href="<?= e(url('admin/comunicacao.php?de_proposta=' . (int)$ps['id'])) ?>" class="btn btn-sm btn-outline-primary mt-2">
                        <i class="bi bi-plus-circle me-1"></i>Criar Pauta de proposta
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Filtros -->
<div class="sgt-card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Buscar</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Título, gancho ou legenda...">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Canal / Rede</label>
            <select name="rede" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach ($redes as $rk => $rm): ?>
                    <option value="<?= e($rk) ?>" <?= $redeFiltro === $rk ? 'selected' : '' ?>><?= e($rm['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Bairro</label>
            <select name="bairro_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach ($bairros as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $bairroFiltro === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Etapa</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">Todas</option>
                <?php foreach ($statuses as $sk => $sm): ?>
                    <option value="<?= e($sk) ?>" <?= $statusFiltro === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-fill">Filtrar</button>
            <a href="<?= e(url('admin/comunicacao.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
        </div>
    </form>
</div>

<!-- Abas Tabela / Kanban -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#paneComTabela" type="button"><i class="bi bi-table me-1"></i>Calendário / Lista (<?= count($pautas) ?>)</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#paneComKanban" type="button"><i class="bi bi-kanban me-1"></i>Fluxo Kanban</button></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="paneComTabela">
        <div class="sgt-card">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Publicação</th>
                        <th>Pauta &amp; Pilar</th>
                        <th>Canal / Formato</th>
                        <th>Bairro / Origem</th>
                        <th>Etapa</th>
                        <th>Métricas</th>
                        <th class="text-end">Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($pautas)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">Nenhuma pauta cadastrada. Clique em "Nova Pauta" para iniciar seu calendário editorial.</td></tr>
                    <?php else: ?>
                        <?php foreach ($pautas as $p): ?>
                            <?php
                            $rm = $redes[$p['rede_social']] ?? ['label' => $p['rede_social'], 'icon' => 'bi-share', 'color' => '#475569'];
                            $sm = $statuses[$p['status']] ?? ['label' => $p['status'], 'badge' => 'secondary'];
                            ?>
                            <tr>
                                <td class="small text-nowrap">
                                    <div class="fw-semibold text-navy"><?= e(format_date($p['data_publicacao'])) ?></div>
                                    <div class="text-muted"><?= e(format_time($p['hora_publicacao'])) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-navy"><?= e($p['titulo']) ?></div>
                                    <div class="small text-muted"><?= e($p['pilar']) ?><?php if ($p['gancho']): ?> · "<?= e(mb_substr((string)$p['gancho'], 0, 70, 'UTF-8')) ?>"<?php endif; ?></div>
                                </td>
                                <td class="small">
                                    <span class="badge" style="background:<?= e($rm['color']) ?>18;color:<?= e($rm['color']) ?>;">
                                        <i class="bi <?= e($rm['icon']) ?> me-1"></i><?= e($rm['label']) ?>
                                    </span>
                                    <div class="text-muted mt-1" style="font-size:0.75rem;"><?= e($p['formato']) ?></div>
                                </td>
                                <td class="small">
                                    <div><?= e($p['bairro_nome'] ?: 'Vitória (Geral)') ?></div>
                                    <?php if ($p['demanda_ident']): ?><span class="badge badge-soft-primary"><?= e($p['demanda_ident']) ?></span><?php endif; ?>
                                    <?php if ($p['proposta_codigo']): ?><span class="badge badge-soft-indigo"><?= e($p['proposta_codigo']) ?></span><?php endif; ?>
                                </td>
                                <td><span class="badge badge-soft-<?= e($sm['badge']) ?>"><?= e($sm['label']) ?></span></td>
                                <td class="small text-nowrap text-muted">
                                    <?php if ((int)$p['alcance'] > 0 || (int)$p['curtidas'] > 0): ?>
                                        <i class="bi bi-eye me-1"></i><?= number_format((int)$p['alcance'], 0, ',', '.') ?>
                                        · <i class="bi bi-heart me-1"></i><?= (int)$p['curtidas'] ?>
                                        · <i class="bi bi-share me-1"></i><?= (int)$p['compartilhamentos'] ?>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <?php if (!empty($p['link_publicacao'])): ?>
                                        <a href="<?= e($p['link_publicacao']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary" title="Abrir publicação"><i class="bi bi-box-arrow-up-right"></i></a>
                                    <?php endif; ?>
                                    <?php if (has_permission('comunicacao', 'editar')): ?>
                                        <a href="<?= e(url('admin/comunicacao.php?editar=' . (int)$p['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Editar"><i class="bi bi-pencil"></i></a>
                                    <?php endif; ?>
                                    <?php if (has_permission('comunicacao', 'excluir')): ?>
                                        <form method="post" class="d-inline" data-confirm="Excluir esta pauta editorial?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="paneComKanban">
        <div class="row g-2">
            <?php
            $kanbanCols = [
                'ideia'     => 'Ideias',
                'roteiro'   => 'Roteiro',
                'gravacao'  => 'Gravação / Edição',
                'agendado'  => 'Agendado',
                'publicado' => 'Publicado',
            ];
            foreach ($kanbanCols as $colKey => $colTitle):
                $colItems = array_filter($pautas, static fn(array $x): bool => $colKey === 'gravacao'
                    ? in_array($x['status'], ['gravacao', 'edicao'], true)
                    : $x['status'] === $colKey);
            ?>
                <div class="col-md">
                    <div class="sgt-card p-2 h-100 bg-light">
                        <div class="fw-bold small text-navy px-1 pb-2 border-bottom mb-2 d-flex justify-content-between">
                            <span><?= e($colTitle) ?></span>
                            <span class="badge bg-white text-dark"><?= count($colItems) ?></span>
                        </div>
                        <?php if (empty($colItems)): ?>
                            <div class="small text-muted text-center py-3">Vazio</div>
                        <?php else: ?>
                            <?php foreach ($colItems as $it): ?>
                                <?php $rm = $redes[$it['rede_social']] ?? ['label' => $it['rede_social'], 'icon' => 'bi-share', 'color' => '#475569']; ?>
                                <div class="bg-white border rounded-3 p-2 mb-2 shadow-sm">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="small fw-semibold" style="color:<?= e($rm['color']) ?>;"><i class="bi <?= e($rm['icon']) ?> me-1"></i><?= e($it['rede_social']) ?></span>
                                        <span class="small text-muted"><?= e(format_date($it['data_publicacao'])) ?></span>
                                    </div>
                                    <div class="fw-semibold small text-navy mb-1"><?= e($it['titulo']) ?></div>
                                    <div class="small text-muted mb-2"><?= e($it['bairro_nome'] ?: 'Vitória') ?> · <?= e($it['pilar']) ?></div>
                                    <?php if (has_permission('comunicacao', 'editar')): ?>
                                        <a href="<?= e(url('admin/comunicacao.php?editar=' . (int)$it['id'])) ?>" class="btn btn-sm btn-outline-primary w-100 py-0">Abrir / Mover</a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Modal Cadastro / Edição -->
<?php if (has_permission('comunicacao', 'criar') || has_permission('comunicacao', 'editar')): ?>
<div class="modal fade" id="modalPauta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editPauta['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= !empty($editPauta['id']) ? 'Editar Pauta Editorial' : 'Nova Pauta de Rede Social' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Título da pauta *</label>
                        <input type="text" name="titulo" class="form-control" required value="<?= e($editPauta['titulo'] ?? '') ?>" placeholder="Ex: Iluminação na Praça de Maruípe — o que ouvimos">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Canal / Rede *</label>
                        <select name="rede_social" class="form-select">
                            <?php foreach ($redes as $rk => $rm): ?>
                                <option value="<?= e($rk) ?>" <?= ($editPauta['rede_social'] ?? 'reels') === $rk ? 'selected' : '' ?>><?= e($rm['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Etapa *</label>
                        <select name="status" class="form-select">
                            <?php foreach ($statuses as $sk => $sm): ?>
                                <option value="<?= e($sk) ?>" <?= ($editPauta['status'] ?? 'ideia') === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Pilar editorial</label>
                        <select name="pilar" class="form-select">
                            <?php foreach ($pilares as $pl): ?>
                                <option value="<?= e($pl) ?>" <?= ($editPauta['pilar'] ?? '') === $pl ? 'selected' : '' ?>><?= e($pl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Formato</label>
                        <select name="formato" class="form-select">
                            <?php foreach ($formatos as $fm): ?>
                                <option value="<?= e($fm) ?>" <?= ($editPauta['formato'] ?? '') === $fm ? 'selected' : '' ?>><?= e($fm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bairro relacionado</label>
                        <select name="bairro_id" class="form-select">
                            <option value="">Vitória (Geral)</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)($editPauta['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Vincular a Visita (opcional)</label>
                        <select name="visita_id" class="form-select">
                            <option value="">Nenhuma</option>
                            <?php foreach ($visitas as $v): ?>
                                <option value="<?= (int)$v['id'] ?>" <?= (int)($editPauta['visita_id'] ?? 0) === (int)$v['id'] ? 'selected' : '' ?>>
                                    <?= e(format_date($v['data_visita']) . ' — ' . $v['bairro_nome'] . ' (' . $v['tipo_atividade'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Vincular a Demanda (opcional)</label>
                        <select name="demanda_id" class="form-select">
                            <option value="">Nenhuma</option>
                            <?php foreach ($demandas as $d): ?>
                                <option value="<?= (int)$d['id'] ?>" <?= (int)($editPauta['demanda_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>>
                                    <?= e($d['identificador'] . ' — ' . $d['bairro_nome'] . ': ' . mb_substr((string)$d['titulo'], 0, 35, 'UTF-8')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Vincular a Proposta (opcional)</label>
                        <select name="proposta_id" class="form-select">
                            <option value="">Nenhuma</option>
                            <?php foreach ($propostas as $pr): ?>
                                <option value="<?= (int)$pr['id'] ?>" <?= (int)($editPauta['proposta_id'] ?? 0) === (int)$pr['id'] ? 'selected' : '' ?>>
                                    <?= e($pr['codigo'] . ' — ' . mb_substr((string)$pr['titulo'], 0, 40, 'UTF-8')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Gancho inicial (primeiros 3 segundos / título da capa)</label>
                        <input type="text" name="gancho" class="form-control" value="<?= e($editPauta['gancho'] ?? '') ?>" placeholder="Ex: Quem passa todo dia por [local] em [bairro] sabe o tamanho desse problema...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Roteiro / Estrutura dos slides</label>
                        <textarea name="roteiro" class="form-control" rows="4"><?= e($editPauta['roteiro'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Legenda sugerida</label>
                        <textarea name="legenda" class="form-control" rows="4"><?= e($editPauta['legenda'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Hashtags</label>
                        <input type="text" name="hashtags" class="form-control" value="<?= e($editPauta['hashtags'] ?? '#VitoriaES #GestaoTerritorial') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Data prevista / publicação</label>
                        <input type="date" name="data_publicacao" class="form-control" value="<?= e($editPauta['data_publicacao'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Horário</label>
                        <input type="time" name="hora_publicacao" class="form-control" value="<?= e(isset($editPauta['hora_publicacao']) ? substr((string)$editPauta['hora_publicacao'], 0, 5) : '') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Link da publicação (após postar)</label>
                        <input type="url" name="link_publicacao" class="form-control" value="<?= e($editPauta['link_publicacao'] ?? '') ?>" placeholder="https://instagram.com/p/...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Responsável pela pauta</label>
                        <select name="responsavel_id" class="form-select">
                            <?php foreach ($usuarios as $u): ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)($editPauta['responsavel_id'] ?? $user['id']) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Alcance</label>
                        <input type="number" name="alcance" class="form-control" min="0" value="<?= (int)($editPauta['alcance'] ?? 0) ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Curtidas</label>
                        <input type="number" name="curtidas" class="form-control" min="0" value="<?= (int)($editPauta['curtidas'] ?? 0) ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Comentários</label>
                        <input type="number" name="comentarios" class="form-control" min="0" value="<?= (int)($editPauta['comentarios'] ?? 0) ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Compartilhamentos</label>
                        <input type="number" name="compartilhamentos" class="form-control" min="0" value="<?= (int)($editPauta['compartilhamentos'] ?? 0) ?>">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/comunicacao.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Pauta</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
