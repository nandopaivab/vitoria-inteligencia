<?php
declare(strict_types=1);

/**
 * API de Demandas Comunitárias.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_auth();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_permission('demandas', 'ver');
    $stmt = $pdo->query(
        'SELECT d.*, b.nome AS bairro_nome, l.nome AS localidade_nome, c.nome AS categoria_nome, c.cor_hex
         FROM demandas d
         INNER JOIN bairros b ON b.id = d.bairro_id
         INNER JOIN demanda_categorias c ON c.id = d.categoria_id
         LEFT JOIN localidades l ON l.id = d.localidade_id
         ORDER BY d.data_registro DESC, d.id DESC LIMIT 300'
    );
    json_response(['ok' => true, 'itens' => $stmt->fetchAll()]);
}

if ($method === 'POST') {
    require_permission('demandas', 'criar');
    require_csrf();

    $titulo    = trim((string)($_POST['titulo'] ?? ''));
    $descricao = trim((string)($_POST['descricao'] ?? ''));
    $catId     = (int)($_POST['categoria_id'] ?? 0);
    $bairroId  = (int)($_POST['bairro_id'] ?? 0);
    $locId     = !empty($_POST['localidade_id']) ? (int)$_POST['localidade_id'] : null;
    $dataReg   = sanitize_date($_POST['data_registro'] ?? null) ?? date('Y-m-d');
    $lat       = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
    $lng       = sanitize_coord($_POST['longitude'] ?? null, -180, 180);
    $prio      = (string)($_POST['prioridade'] ?? 'media');
    if (!in_array($prio, ['baixa', 'media', 'alta', 'urgente'], true)) {
        $prio = 'media';
    }

    if ($titulo === '' || $descricao === '' || $catId <= 0 || $bairroId <= 0) {
        json_response(['ok' => false, 'erro' => 'Preencha título, descrição, categoria e bairro.'], 422);
    }

    $ident = generate_demanda_identificador();

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO demandas (identificador, titulo, descricao, categoria_id, bairro_id, localidade_id, latitude, longitude, data_registro, status, prioridade, responsavel_id, criado_por)
             VALUES (:ident, :tit, :desc, :cid, :bid, :lid, :lat, :lng, :dt, :st, :prio, :rid, :uid)'
        );
        $stmt->execute([
            ':ident' => $ident,
            ':tit'   => $titulo,
            ':desc'  => $descricao,
            ':cid'   => $catId,
            ':bid'   => $bairroId,
            ':lid'   => $locId,
            ':lat'   => $lat,
            ':lng'   => $lng,
            ':dt'    => $dataReg,
            ':st'    => 'nova',
            ':prio'  => $prio,
            ':rid'   => (int)$user['id'],
            ':uid'   => (int)$user['id'],
        ]);
        $newId = (int)$pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO demanda_historico (demanda_id, status_anterior, status_novo, comentario, usuario_id)
             VALUES (:did, NULL, :st, :com, :uid)'
        )->execute([
            ':did' => $newId,
            ':st'  => 'nova',
            ':com' => 'Demanda registrada via mapa territorial.',
            ':uid' => (int)$user['id'],
        ]);

        $pdo->commit();
        audit_log('demandas', 'criar_api', $newId, "Demanda {$ident} cadastrada via API/Mapa");
        json_response(['ok' => true, 'id' => $newId, 'identificador' => $ident, 'mensagem' => "Demanda {$ident} registrada com sucesso."], 201);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        json_response(['ok' => false, 'erro' => 'Erro ao salvar demanda.'], 500);
    }
}

json_response(['ok' => false, 'erro' => 'Método não permitido.'], 405);
