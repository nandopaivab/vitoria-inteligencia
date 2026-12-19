<?php
declare(strict_types=1);

/**
 * API de Localidades: listagem por bairro, histórico territorial completo e cadastro rápido pelo mapa.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_auth();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'listar');

if ($method === 'GET') {
    if (!has_permission('localidades', 'ver') && !has_permission('mapa', 'ver')) {
        json_response(['ok' => false, 'erro' => 'Sem permissão para consultar localidades.'], 403);
    }

    if ($action === 'por_bairro') {
        $bairroId = (int)($_GET['bairro_id'] ?? 0);
        if ($bairroId <= 0) {
            json_response(['ok' => true, 'itens' => []]);
        }
        $stmt = $pdo->prepare(
            'SELECT id, nome, tipo, endereco, latitude, longitude
             FROM localidades WHERE bairro_id = :bid AND ativo = 1 ORDER BY nome ASC'
        );
        $stmt->execute([':bid' => $bairroId]);
        json_response(['ok' => true, 'itens' => $stmt->fetchAll()]);
    }

    if ($action === 'historico') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            json_response(['ok' => false, 'erro' => 'Localidade inválida.'], 400);
        }
        $stmtLoc = $pdo->prepare(
            'SELECT l.*, b.nome AS bairro_nome, b.regiao_administrativa
             FROM localidades l
             INNER JOIN bairros b ON b.id = l.bairro_id
             WHERE l.id = :id LIMIT 1'
        );
        $stmtLoc->execute([':id' => $id]);
        $loc = $stmtLoc->fetch();
        if (!$loc) {
            json_response(['ok' => false, 'erro' => 'Localidade não encontrada.'], 404);
        }

        $stmtVis = $pdo->prepare(
            'SELECT v.id, v.data_visita, v.horario, v.tipo_atividade, v.status, v.descricao, u.nome AS responsavel_nome
             FROM visitas v
             LEFT JOIN usuarios u ON u.id = v.responsavel_id
             WHERE v.localidade_id = :id
             ORDER BY v.data_visita DESC, v.horario DESC LIMIT 50'
        );
        $stmtVis->execute([':id' => $id]);

        $stmtDem = $pdo->prepare(
            'SELECT d.id, d.identificador, d.titulo, d.status, d.data_registro, c.nome AS categoria_nome, c.cor_hex
             FROM demandas d
             INNER JOIN demanda_categorias c ON c.id = d.categoria_id
             WHERE d.localidade_id = :id
             ORDER BY d.data_registro DESC, d.id DESC LIMIT 50'
        );
        $stmtDem->execute([':id' => $id]);

        $stmtEv = $pdo->prepare(
            'SELECT a.id, a.titulo, a.tipo, a.data_inicio, a.hora_inicio, a.status, u.nome AS responsavel_nome
             FROM agenda_eventos a
             LEFT JOIN usuarios u ON u.id = a.responsavel_id
             WHERE a.localidade_id = :id
             ORDER BY a.data_inicio DESC, a.hora_inicio DESC LIMIT 50'
        );
        $stmtEv->execute([':id' => $id]);

        json_response([
            'ok'         => true,
            'localidade' => $loc,
            'visitas'    => $stmtVis->fetchAll(),
            'demandas'   => $stmtDem->fetchAll(),
            'eventos'    => $stmtEv->fetchAll(),
        ]);
    }

    // Listagem geral
    $stmt = $pdo->query(
        'SELECT l.id, l.nome, l.tipo, l.bairro_id, b.nome AS bairro_nome, l.endereco, l.latitude, l.longitude, l.ativo
         FROM localidades l
         INNER JOIN bairros b ON b.id = l.bairro_id
         ORDER BY b.nome ASC, l.nome ASC'
    );
    json_response(['ok' => true, 'itens' => $stmt->fetchAll()]);
}

if ($method === 'POST') {
    require_permission('localidades', 'criar');
    require_csrf();

    $bairroId = (int)($_POST['bairro_id'] ?? 0);
    $nome     = trim((string)($_POST['nome'] ?? ''));
    $tipo     = trim((string)($_POST['tipo'] ?? 'Equipamento Público'));
    $endereco = trim((string)($_POST['endereco'] ?? ''));
    $ref      = trim((string)($_POST['ponto_referencia'] ?? ''));
    $obs      = trim((string)($_POST['observacoes'] ?? ''));
    $lat      = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
    $lng      = sanitize_coord($_POST['longitude'] ?? null, -180, 180);

    if ($bairroId <= 0 || $nome === '') {
        json_response(['ok' => false, 'erro' => 'Informe o bairro e o nome da localidade.'], 422);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO localidades (bairro_id, nome, tipo, endereco, ponto_referencia, latitude, longitude, observacoes, ativo, criado_por)
         VALUES (:bid, :nome, :tipo, :end, :ref, :lat, :lng, :obs, 1, :uid)'
    );
    $stmt->execute([
        ':bid'  => $bairroId,
        ':nome' => $nome,
        ':tipo' => $tipo !== '' ? $tipo : 'Equipamento Público',
        ':end'  => $endereco !== '' ? $endereco : null,
        ':ref'  => $ref !== '' ? $ref : null,
        ':lat'  => $lat,
        ':lng'  => $lng,
        ':obs'  => $obs !== '' ? $obs : null,
        ':uid'  => (int)$user['id'],
    ]);
    $newId = (int)$pdo->lastInsertId();
    audit_log('localidades', 'criar_mapa', $newId, "Localidade '{$nome}' cadastrada via API/Mapa");

    json_response(['ok' => true, 'id' => $newId, 'mensagem' => 'Localidade cadastrada com sucesso.'], 201);
}

json_response(['ok' => false, 'erro' => 'Método não permitido.'], 405);
