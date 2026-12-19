<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('configuracoes', 'ver');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_permission('configuracoes', 'editar');
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar_geral') {
        $campos = [
            'sistema_nome'                 => trim((string)($_POST['sistema_nome'] ?? 'SGT — Gestão Territorial e Administrativa')),
            'sistema_subtitulo'            => trim((string)($_POST['sistema_subtitulo'] ?? '')),
            'municipio_nome'               => trim((string)($_POST['municipio_nome'] ?? 'Vitória')),
            'municipio_uf'                 => strtoupper(substr(trim((string)($_POST['municipio_uf'] ?? 'ES')), 0, 2)),
            'mapa_lat_padrao'              => (string)(sanitize_coord($_POST['mapa_lat_padrao'] ?? '-20.3155', -90, 90) ?? -20.3155),
            'mapa_lng_padrao'              => (string)(sanitize_coord($_POST['mapa_lng_padrao'] ?? '-40.3128', -180, 180) ?? -40.3128),
            'mapa_zoom_padrao'             => (string)max(5, min(18, (int)($_POST['mapa_zoom_padrao'] ?? 13))),
            'sessao_timeout_minutos'       => (string)max(5, min(480, (int)($_POST['sessao_timeout_minutos'] ?? 60))),
            'login_max_tentativas'         => (string)max(3, min(20, (int)($_POST['login_max_tentativas'] ?? 5))),
            'lgpd_retencao_contatos_meses' => (string)max(1, min(120, (int)($_POST['lgpd_retencao_contatos_meses'] ?? 24))),
            'lgpd_retencao_logs_meses'     => (string)max(3, min(120, (int)($_POST['lgpd_retencao_logs_meses'] ?? 36))),
            'lgpd_encarregado_contato'     => trim((string)($_POST['lgpd_encarregado_contato'] ?? '')),
        ];

        foreach ($campos as $k => $v) {
            set_config($k, $v);
        }
        audit_log('configuracoes', 'atualizar_parametros', null, 'Parâmetros gerais, segurança e LGPD atualizados');
        flash_set('success', 'Configurações salvas com sucesso.');
        redirect('admin/configuracoes.php');
    }

    if ($acao === 'expurgar_logs') {
        $meses = max(3, (int)get_config('lgpd_retencao_logs_meses', '36'));
        $corte = date('Y-m-d H:i:s', strtotime("-{$meses} months"));
        $stmt = $pdo->prepare('DELETE FROM logs_auditoria WHERE criado_em < :corte');
        $stmt->execute([':corte' => $corte]);
        $removidos = $stmt->rowCount();
        $pdo->prepare('DELETE FROM login_tentativas WHERE criado_em < :corte')->execute([':corte' => date('Y-m-d H:i:s', strtotime('-90 days'))]);
        audit_log('configuracoes', 'politica_retencao_logs', null, "Expurgo de logs anteriores a {$corte}: {$removidos} registro(s) removido(s)");
        flash_set('success', "Rotina de retenção executada: {$removidos} log(s) antigo(s) removido(s).");
        redirect('admin/configuracoes.php');
    }

    if ($acao === 'excluir_geojson') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT nome, arquivo_nome FROM camadas_geojson WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        $row = $st->fetch();
        if ($row) {
            $pdo->prepare('DELETE FROM camadas_geojson WHERE id = :id')->execute([':id' => $id]);
            $p = SGT_ROOT . '/uploads/geojson/' . basename((string)$row['arquivo_nome']);
            if (is_file($p)) {
                @unlink($p);
            }
            audit_log('configuracoes', 'excluir_geojson', $id, "Camada GeoJSON '{$row['nome']}' excluída");
            flash_set('success', 'Camada GeoJSON removida.');
        }
        redirect('admin/configuracoes.php');
    }
}

$cfg = get_all_configs(true);
$camadas = $pdo->query('SELECT * FROM camadas_geojson ORDER BY id DESC')->fetchAll();
$contatosVencidos = (int)$pdo->query("SELECT COUNT(*) FROM contatos_administrativos WHERE status <> 'anonimizado' AND retencao_ate < CURDATE()")->fetchColumn();
$installerLocked = is_file(SGT_ROOT . '/install/install.lock') || !is_dir(SGT_ROOT . '/install');

$pageTitle = 'Configurações do Sistema';
$activeMenu = 'configuracoes';
include SGT_ROOT . '/includes/header.php';
?>

<div class="mb-3">
    <h2 class="h5 fw-bold text-navy mb-0">Configurações e Governança</h2>
    <p class="text-muted small mb-0">Parâmetros institucionais, mapa padrão, política de retenção LGPD, segurança e camadas GeoJSON.</p>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <form method="post" class="sgt-card p-3 p-md-4 mb-3">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_geral">

            <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-sliders me-2 text-teal"></i>Identidade e Território Padrão</h3>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Nome institucional do sistema</label>
                    <input type="text" name="sistema_nome" class="form-control" required value="<?= e($cfg['sistema_nome'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Subtítulo (tela de login)</label>
                    <input type="text" name="sistema_subtitulo" class="form-control" value="<?= e($cfg['sistema_subtitulo'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Município padrão</label>
                    <input type="text" name="municipio_nome" class="form-control" value="<?= e($cfg['municipio_nome'] ?? 'Vitória') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">UF</label>
                    <input type="text" name="municipio_uf" class="form-control" maxlength="2" value="<?= e($cfg['municipio_uf'] ?? 'ES') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Latitude</label>
                    <input type="text" name="mapa_lat_padrao" class="form-control" value="<?= e($cfg['mapa_lat_padrao'] ?? '-20.3155') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Longitude</label>
                    <input type="text" name="mapa_lng_padrao" class="form-control" value="<?= e($cfg['mapa_lng_padrao'] ?? '-40.3128') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Zoom</label>
                    <input type="number" name="mapa_zoom_padrao" class="form-control" min="5" max="18" value="<?= e($cfg['mapa_zoom_padrao'] ?? '13') ?>">
                </div>
            </div>

            <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-shield-lock me-2 text-teal"></i>Segurança e Política de Retenção LGPD</h3>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Expiração da sessão por inatividade (minutos)</label>
                    <input type="number" name="sessao_timeout_minutos" class="form-control" min="5" max="480" value="<?= e($cfg['sessao_timeout_minutos'] ?? '60') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Máximo de tentativas de login em 15 min</label>
                    <input type="number" name="login_max_tentativas" class="form-control" min="3" max="20" value="<?= e($cfg['login_max_tentativas'] ?? '5') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Retenção padrão de contatos (meses)</label>
                    <input type="number" name="lgpd_retencao_contatos_meses" class="form-control" min="1" max="120" value="<?= e($cfg['lgpd_retencao_contatos_meses'] ?? '24') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Retenção de logs de auditoria (meses)</label>
                    <input type="number" name="lgpd_retencao_logs_meses" class="form-control" min="3" max="120" value="<?= e($cfg['lgpd_retencao_logs_meses'] ?? '36') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Canal do Encarregado (DPO)</label>
                    <input type="text" name="lgpd_encarregado_contato" class="form-control" value="<?= e($cfg['lgpd_encarregado_contato'] ?? '') ?>" placeholder="dpo@instituicao.gov.br">
                </div>
            </div>

            <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Salvar Configurações</button>
        </form>

        <!-- Camadas GeoJSON -->
        <div class="sgt-card p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-layers me-2 text-teal"></i>Camadas GeoJSON Importadas</h3>
                <a href="<?= e(url('admin/mapa.php')) ?>" class="btn btn-sm btn-outline-primary">Importar no Mapa</a>
            </div>
            <?php if (empty($camadas)): ?>
                <div class="small text-muted">Nenhuma camada GeoJSON importada até o momento.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Nome</th><th>Arquivo</th><th>Importado em</th><th class="text-end">Ação</th></tr></thead>
                        <tbody>
                        <?php foreach ($camadas as $cm): ?>
                            <tr>
                                <td class="fw-semibold small"><?= e($cm['nome']) ?></td>
                                <td class="small text-muted"><code><?= e($cm['arquivo_nome']) ?></code></td>
                                <td class="small text-muted"><?= e(format_datetime($cm['criado_em'])) ?></td>
                                <td class="text-end">
                                    <form method="post" class="d-inline" data-confirm="Remover permanentemente esta camada GeoJSON?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="acao" value="excluir_geojson">
                                        <input type="hidden" name="id" value="<?= (int)$cm['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="sgt-card p-3 mb-3">
            <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-cpu me-2 text-teal"></i>Estado do Ambiente</h3>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span>Versão do PHP</span><strong><?= e(PHP_VERSION) ?></strong>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span>PDO MySQL</span><span class="badge badge-soft-success"><?= extension_loaded('pdo_mysql') ? 'Ativo' : 'Indisponível' ?></span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span>Exportação XLSX (ZipArchive)</span><span class="badge <?= class_exists('ZipArchive') ? 'badge-soft-success' : 'badge-soft-warning' ?>"><?= class_exists('ZipArchive') ? 'Nativo' : 'Fallback XML' ?></span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span>Instalador protegido</span>
                    <span class="badge <?= $installerLocked ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= $installerLocked ? 'Bloqueado' : 'Aberto!' ?></span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span>Contatos com retenção vencida</span>
                    <span class="badge <?= $contatosVencidos > 0 ? 'badge-soft-warning' : 'badge-soft-success' ?>"><?= $contatosVencidos ?></span>
                </li>
            </ul>
        </div>

        <div class="sgt-card p-3">
            <h3 class="h6 fw-bold text-navy mb-2"><i class="bi bi-trash3 me-2 text-teal"></i>Rotina de Retenção de Dados</h3>
            <p class="small text-muted mb-3">
                Remove logs de auditoria mais antigos que <strong><?= e($cfg['lgpd_retencao_logs_meses'] ?? '36') ?> meses</strong>
                e registros de tentativas de login com mais de 90 dias, conforme política de retenção configurada.
            </p>
            <form method="post" data-confirm="Executar a rotina de expurgo de logs antigos agora?">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="expurgar_logs">
                <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                    <i class="bi bi-eraser me-1"></i>Executar Expurgo de Logs Antigos
                </button>
            </form>
        </div>
    </div>
</div>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
