<?php
declare(strict_types=1);

/**
 * API de Visitas e Atividades de Campo.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_auth();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_permission('visitas', 'ver');
    $stmt = $pdo->query(
        'SELECT v.*, b.nome AS bairro_nome, l.nome AS localidade_nome, u.nome AS responsavel_nome
         FROM visitas v
         INNER JOIN bairros b ON b.id = v.bairro_id
         LEFT JOIN localidades l ON l.id = v.localidade_id
         LEFT JOIN usuarios u ON u.id = v.responsavel_id
         ORDER BY v.data_visita DESC, v.horario DESC LIMIT 300'
    );
    json_response(['ok' => true, 'itens' => $stmt->fetchAll()]);
}

if ($method === 'POST') {
    require_permission('visitas', 'criar');
    require_csrf();

    $dataVisita = sanitize_date($_POST['data_visita'] ?? null);
    $horario    = sanitize_time($_POST['horario'] ?? null);
    $bairroId   = (int)($_POST['bairro_id'] ?? 0);
    $locId      = !empty($_POST['localidade_id']) ? (int)$_POST['localidade_id'] : null;
    $tipo       = trim((string)($_POST['tipo_atividade'] ?? ''));
    $status     = (string)($_POST['status'] ?? 'realizada');
    if (!in_array($status, ['realizada', 'agendada', 'cancelada'], true)) {
        $status = 'realizada';
    }
    $respId     = !empty($_POST['responsavel_id']) ? (int)$_POST['responsavel_id'] : (int)$user['id'];
    $lat        = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
    $lng        = sanitize_coord($_POST['longitude'] ?? null, -180, 180);
    $descricao  = trim((string)($_POST['descricao'] ?? ''));
    $obs        = trim((string)($_POST['observacoes'] ?? ''));

    if (!$dataVisita || !$horario || $bairroId <= 0 || $tipo === '' || $descricao === '') {
        json_response(['ok' => false, 'erro' => 'Preencha data, horário, bairro, tipo de atividade e descrição.'], 422);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO visitas (data_visita, horario, bairro_id, localidade_id, tipo_atividade, status, latitude, longitude, responsavel_id, descricao, observacoes, criado_por)
         VALUES (:dv, :hr, :bid, :lid, :tipo, :st, :lat, :lng, :rid, :desc, :obs, :uid)'
    );
    $stmt->execute([
        ':dv'   => $dataVisita,
        ':hr'   => $horario,
        ':bid'  => $bairroId,
        ':lid'  => $locId,
        ':tipo' => $tipo,
        ':st'   => $status,
        ':lat'  => $lat,
        ':lng'  => $lng,
        ':rid'  => $respId,
        ':desc' => $descricao,
        ':obs'  => $obs !== '' ? $obs : null,
        ':uid'  => (int)$user['id'],
    ]);
    $newId = (int)$pdo->lastInsertId();
    audit_log('visitas', 'criar_api', $newId, "Visita '{$tipo}' em {$dataVisita} registrada via API/Mapa");

    json_response(['ok' => true, 'id' => $newId, 'mensagem' => 'Visita registrada com sucesso.'], 201);
}

json_response(['ok' => false, 'erro' => 'Método não permitido.'], 405);
