<?php
declare(strict_types=1);

/**
 * API do Mapa Territorial: fornece camadas georreferenciadas com filtros
 * e gerencia upload/leitura segura de arquivos GeoJSON.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_permission('mapa', 'ver');
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$action = (string)($_GET['action'] ?? $_POST['action'] ?? 'dados');

// Download / leitura autenticada de camada GeoJSON armazenada
if ($method === 'GET' && $action === 'geojson') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT arquivo_nome FROM camadas_geojson WHERE id = :id AND ativo = 1 LIMIT 1');
    $stmt->execute([':id' => $id]);
    $file = $stmt->fetchColumn();
    if (!$file) {
        json_response(['ok' => false, 'erro' => 'Camada GeoJSON não encontrada.'], 404);
    }
    $safeBase = basename((string)$file);
    $fullPath = SGT_ROOT . '/uploads/geojson/' . $safeBase;
    if (!is_file($fullPath)) {
        json_response(['ok' => false, 'erro' => 'Arquivo GeoJSON indisponível no servidor.'], 404);
    }
    header('Content-Type: application/geo+json; charset=UTF-8');
    header('Cache-Control: private, max-age=300');
    readfile($fullPath);
    exit;
}

// Camada embutida de Regiões Administrativas de Vitória/ES enriquecida com intensidade real do banco
if ($method === 'GET' && $action === 'regioes_geojson') {
    $geoFile = SGT_ROOT . '/install/vitoria_regioes.geojson';
    if (!is_file($geoFile)) {
        json_response(['ok' => false, 'erro' => 'Arquivo de regiões não disponível.'], 404);
    }
    $geo = json_decode((string)file_get_contents($geoFile), true);
    if (!is_array($geo) || empty($geo['features'])) {
        json_response(['ok' => false, 'erro' => 'GeoJSON de regiões inválido.'], 500);
    }

    $statsRows = $pdo->query(
        "SELECT COALESCE(b.regiao_administrativa, '') AS regiao,
                COUNT(DISTINCT b.id) AS bairros,
                (SELECT COUNT(*) FROM visitas v INNER JOIN bairros b2 ON b2.id = v.bairro_id WHERE b2.regiao_administrativa = b.regiao_administrativa) AS visitas,
                (SELECT COUNT(*) FROM demandas d INNER JOIN bairros b2 ON b2.id = d.bairro_id WHERE b2.regiao_administrativa = b.regiao_administrativa) AS demandas,
                (SELECT COUNT(*) FROM voluntarios vl INNER JOIN bairros b2 ON b2.id = vl.bairro_id WHERE b2.regiao_administrativa = b.regiao_administrativa AND vl.status = 'ativo') AS voluntarios,
                (SELECT COUNT(*) FROM propostas pr LEFT JOIN bairros b2 ON b2.id = pr.bairro_id WHERE COALESCE(pr.regiao_administrativa, b2.regiao_administrativa) = b.regiao_administrativa) AS propostas
         FROM bairros b
         WHERE b.ativo = 1 AND b.regiao_administrativa IS NOT NULL AND b.regiao_administrativa <> ''
         GROUP BY b.regiao_administrativa"
    )->fetchAll();

    $byReg = [];
    foreach ($statsRows as $r) {
        $byReg[(string)$r['regiao']] = $r;
    }

    foreach ($geo['features'] as &$feat) {
        $regName = (string)($feat['properties']['regiao'] ?? '');
        $s = $byReg[$regName] ?? ['bairros' => 0, 'visitas' => 0, 'demandas' => 0, 'voluntarios' => 0, 'propostas' => 0];
        $vis = (int)$s['visitas'];
        $dem = (int)$s['demandas'];
        $feat['properties']['bairros']     = (int)$s['bairros'];
        $feat['properties']['visitas']     = $vis;
        $feat['properties']['demandas']    = $dem;
        $feat['properties']['voluntarios'] = (int)$s['voluntarios'];
        $feat['properties']['propostas']   = (int)$s['propostas'];
        $feat['properties']['intensidade'] = $vis + $dem;
    }
    unset($feat);

    header('Content-Type: application/geo+json; charset=UTF-8');
    header('Cache-Control: private, max-age=60');
    echo json_encode($geo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Upload seguro de GeoJSON
if ($method === 'POST' && $action === 'upload_geojson') {
    require_permission('mapa', 'criar');
    require_csrf();

    $nome = trim((string)($_POST['nome'] ?? ''));
    $desc = trim((string)($_POST['descricao'] ?? ''));
    $corBorda = sanitize_hex_color($_POST['cor_borda'] ?? '#0F2942', '#0F2942');
    $corFill  = sanitize_hex_color($_POST['cor_preenchimento'] ?? '#0D7C66', '#0D7C66');
    $opacidade = max(0.05, min(0.95, (float)($_POST['opacidade'] ?? 0.25)));

    if ($nome === '') {
        json_response(['ok' => false, 'erro' => 'Informe um nome para a camada GeoJSON.'], 422);
    }
    if (empty($_FILES['arquivo']) || (int)$_FILES['arquivo']['error'] !== UPLOAD_ERR_OK) {
        json_response(['ok' => false, 'erro' => 'Selecione um arquivo .geojson ou .json válido.'], 422);
    }

    $maxBytes = 5 * 1024 * 1024; // 5 MB
    if ((int)$_FILES['arquivo']['size'] > $maxBytes) {
        json_response(['ok' => false, 'erro' => 'O arquivo GeoJSON excede o limite de 5 MB.'], 422);
    }

    $origName = (string)$_FILES['arquivo']['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['geojson', 'json'], true)) {
        json_response(['ok' => false, 'erro' => 'Extensão não permitida. Envie apenas .geojson ou .json.'], 422);
    }

    $raw = file_get_contents((string)$_FILES['arquivo']['tmp_name']);
    if ($raw === false) {
        json_response(['ok' => false, 'erro' => 'Não foi possível ler o arquivo enviado.'], 500);
    }

    $decoded = json_decode($raw, true);
    $validTypes = ['FeatureCollection', 'Feature', 'Polygon', 'MultiPolygon', 'Point', 'MultiPoint', 'LineString', 'MultiLineString', 'GeometryCollection'];
    if (!is_array($decoded) || empty($decoded['type']) || !in_array($decoded['type'], $validTypes, true)) {
        json_response(['ok' => false, 'erro' => 'Estrutura GeoJSON inválida. Certifique-se de que o JSON segue a especificação RFC 7946.'], 422);
    }

    $dir = SGT_ROOT . '/uploads/geojson';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $storedName = 'layer_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.geojson';
    // Re-encodar JSON limpo para neutralizar qualquer conteúdo espúrio
    $cleanJson = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($cleanJson === false || file_put_contents($dir . '/' . $storedName, $cleanJson, LOCK_EX) === false) {
        json_response(['ok' => false, 'erro' => 'Falha ao gravar camada no diretório de uploads.'], 500);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO camadas_geojson (nome, descricao, arquivo_nome, cor_borda, cor_preenchimento, opacidade, visivel_padrao, ativo, criado_por)
         VALUES (:nome, :desc, :arq, :cb, :cf, :op, 1, 1, :uid)'
    );
    $stmt->execute([
        ':nome' => $nome,
        ':desc' => $desc !== '' ? $desc : null,
        ':arq'  => $storedName,
        ':cb'   => $corBorda,
        ':cf'   => $corFill,
        ':op'   => $opacidade,
        ':uid'  => (int)$user['id'],
    ]);
    $newId = (int)$pdo->lastInsertId();
    audit_log('mapa', 'importar_geojson', $newId, "Camada GeoJSON '{$nome}' importada ({$storedName})");

    json_response(['ok' => true, 'id' => $newId, 'mensagem' => 'Camada GeoJSON importada com sucesso!'], 201);
}

// Excluir camada GeoJSON
if ($method === 'POST' && $action === 'excluir_geojson') {
    require_permission('mapa', 'excluir');
    require_csrf();

    $id = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT nome, arquivo_nome FROM camadas_geojson WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_response(['ok' => false, 'erro' => 'Camada não encontrada.'], 404);
    }
    $pdo->prepare('DELETE FROM camadas_geojson WHERE id = :id')->execute([':id' => $id]);
    $path = SGT_ROOT . '/uploads/geojson/' . basename((string)$row['arquivo_nome']);
    if (is_file($path)) {
        @unlink($path);
    }
    audit_log('mapa', 'excluir_geojson', $id, "Camada GeoJSON '{$row['nome']}' removida");
    json_response(['ok' => true, 'mensagem' => 'Camada removida com sucesso.']);
}

// GET padrão: retorna todos os pontos filtrados do mapa
$bairroId    = (int)($_GET['bairro_id'] ?? 0);
$tipoLoc     = trim((string)($_GET['tipo_localidade'] ?? ''));
$categoriaId = (int)($_GET['categoria_id'] ?? 0);
$statusDem   = trim((string)($_GET['status_demanda'] ?? ''));
$dataInicio  = sanitize_date($_GET['data_inicio'] ?? null);
$dataFim     = sanitize_date($_GET['data_fim'] ?? null);

// 1. Bairros
$bWhere = ['b.ativo = 1', 'b.latitude IS NOT NULL', 'b.longitude IS NOT NULL'];
$bParams = [];
if ($bairroId > 0) {
    $bWhere[] = 'b.id = :bid';
    $bParams[':bid'] = $bairroId;
}
$stmtB = $pdo->prepare(
    'SELECT b.id, b.nome, b.regiao_administrativa, b.latitude, b.longitude,
            (SELECT COUNT(*) FROM localidades l WHERE l.bairro_id = b.id AND l.ativo = 1) AS total_localidades,
            (SELECT COUNT(*) FROM visitas v WHERE v.bairro_id = b.id) AS total_visitas,
            (SELECT COUNT(*) FROM demandas d WHERE d.bairro_id = b.id) AS total_demandas
     FROM bairros b WHERE ' . implode(' AND ', $bWhere) . ' ORDER BY b.nome ASC'
);
$stmtB->execute($bParams);
$bairros = $stmtB->fetchAll();

// 2. Localidades
$lWhere = ['l.ativo = 1', 'l.latitude IS NOT NULL', 'l.longitude IS NOT NULL'];
$lParams = [];
if ($bairroId > 0) {
    $lWhere[] = 'l.bairro_id = :bid';
    $lParams[':bid'] = $bairroId;
}
if ($tipoLoc !== '') {
    $lWhere[] = 'l.tipo = :tloc';
    $lParams[':tloc'] = $tipoLoc;
}
$stmtL = $pdo->prepare(
    'SELECT l.id, l.nome, l.tipo, l.endereco, l.latitude, l.longitude, l.bairro_id, b.nome AS bairro_nome,
            (SELECT COUNT(*) FROM visitas v WHERE v.localidade_id = l.id) AS total_visitas,
            (SELECT COUNT(*) FROM demandas d WHERE d.localidade_id = l.id) AS total_demandas
     FROM localidades l
     INNER JOIN bairros b ON b.id = l.bairro_id
     WHERE ' . implode(' AND ', $lWhere) . ' ORDER BY l.nome ASC'
);
$stmtL->execute($lParams);
$localidades = $stmtL->fetchAll();

// 3. Visitas
$vWhere = ['COALESCE(v.latitude, l.latitude, b.latitude) IS NOT NULL', 'COALESCE(v.longitude, l.longitude, b.longitude) IS NOT NULL'];
$vParams = [];
if ($bairroId > 0) {
    $vWhere[] = 'v.bairro_id = :bid';
    $vParams[':bid'] = $bairroId;
}
if ($dataInicio) {
    $vWhere[] = 'v.data_visita >= :di';
    $vParams[':di'] = $dataInicio;
}
if ($dataFim) {
    $vWhere[] = 'v.data_visita <= :df';
    $vParams[':df'] = $dataFim;
}
$stmtV = $pdo->prepare(
    'SELECT v.id, v.data_visita, v.horario, v.tipo_atividade, v.status, v.descricao,
            COALESCE(v.latitude, l.latitude, b.latitude) AS lat,
            COALESCE(v.longitude, l.longitude, b.longitude) AS lng,
            b.nome AS bairro_nome, l.nome AS localidade_nome, u.nome AS responsavel_nome
     FROM visitas v
     INNER JOIN bairros b ON b.id = v.bairro_id
     LEFT JOIN localidades l ON l.id = v.localidade_id
     LEFT JOIN usuarios u ON u.id = v.responsavel_id
     WHERE ' . implode(' AND ', $vWhere) . '
     ORDER BY v.data_visita DESC LIMIT 500'
);
$stmtV->execute($vParams);
$visitas = $stmtV->fetchAll();

// 4. Reuniões e Eventos (Agenda)
$eWhere = ["a.status <> 'cancelado'", 'COALESCE(a.latitude, l.latitude, b.latitude) IS NOT NULL', 'COALESCE(a.longitude, l.longitude, b.longitude) IS NOT NULL'];
$eParams = [];
if ($bairroId > 0) {
    $eWhere[] = 'a.bairro_id = :bid';
    $eParams[':bid'] = $bairroId;
}
if ($dataInicio) {
    $eWhere[] = 'a.data_inicio >= :di';
    $eParams[':di'] = $dataInicio;
}
if ($dataFim) {
    $eWhere[] = 'a.data_inicio <= :df';
    $eParams[':df'] = $dataFim;
}
$stmtE = $pdo->prepare(
    'SELECT a.id, a.titulo, a.tipo, a.data_inicio, a.hora_inicio, a.status, a.local_texto,
            COALESCE(a.latitude, l.latitude, b.latitude) AS lat,
            COALESCE(a.longitude, l.longitude, b.longitude) AS lng,
            b.nome AS bairro_nome, l.nome AS localidade_nome
     FROM agenda_eventos a
     LEFT JOIN bairros b ON b.id = a.bairro_id
     LEFT JOIN localidades l ON l.id = a.localidade_id
     WHERE ' . implode(' AND ', $eWhere) . '
     ORDER BY a.data_inicio DESC LIMIT 500'
);
$stmtE->execute($eParams);
$eventos = $stmtE->fetchAll();

// 5. Demandas por categoria
$dWhere = ['COALESCE(d.latitude, l.latitude, b.latitude) IS NOT NULL', 'COALESCE(d.longitude, l.longitude, b.longitude) IS NOT NULL'];
$dParams = [];
if ($bairroId > 0) {
    $dWhere[] = 'd.bairro_id = :bid';
    $dParams[':bid'] = $bairroId;
}
if ($categoriaId > 0) {
    $dWhere[] = 'd.categoria_id = :cid';
    $dParams[':cid'] = $categoriaId;
}
if ($statusDem !== '' && array_key_exists($statusDem, demanda_statuses())) {
    $dWhere[] = 'd.status = :st';
    $dParams[':st'] = $statusDem;
}
if ($dataInicio) {
    $dWhere[] = 'd.data_registro >= :di';
    $dParams[':di'] = $dataInicio;
}
if ($dataFim) {
    $dWhere[] = 'd.data_registro <= :df';
    $dParams[':df'] = $dataFim;
}
$stmtD = $pdo->prepare(
    'SELECT d.id, d.identificador, d.titulo, d.status, d.prioridade, d.data_registro,
            COALESCE(d.latitude, l.latitude, b.latitude) AS lat,
            COALESCE(d.longitude, l.longitude, b.longitude) AS lng,
            c.nome AS categoria_nome, c.cor_hex, b.nome AS bairro_nome, l.nome AS localidade_nome
     FROM demandas d
     INNER JOIN demanda_categorias c ON c.id = d.categoria_id
     INNER JOIN bairros b ON b.id = d.bairro_id
     LEFT JOIN localidades l ON l.id = d.localidade_id
     WHERE ' . implode(' AND ', $dWhere) . '
     ORDER BY d.data_registro DESC LIMIT 500'
);
$stmtD->execute($dParams);
$demandas = $stmtD->fetchAll();

// 6. Camadas GeoJSON ativas
$camadas = $pdo->query(
    'SELECT id, nome, descricao, cor_borda, cor_preenchimento, opacidade, visivel_padrao
     FROM camadas_geojson WHERE ativo = 1 ORDER BY id DESC'
)->fetchAll();

json_response([
    'ok'          => true,
    'bairros'     => $bairros,
    'localidades' => $localidades,
    'visitas'     => $visitas,
    'eventos'     => $eventos,
    'demandas'    => $demandas,
    'camadas'     => $camadas,
]);
