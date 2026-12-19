<?php
declare(strict_types=1);

/**
 * API da Agenda: retorna compromissos + visitas no intervalo selecionado.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_permission('agenda', 'ver');
$pdo = db();

$inicio = sanitize_date($_GET['inicio'] ?? null) ?? date('Y-m-01');
$fim    = sanitize_date($_GET['fim'] ?? null) ?? date('Y-m-t');
$tipo   = trim((string)($_GET['tipo'] ?? ''));

$eventos = [];

// 1. Eventos da Agenda
$whereA = ['a.data_inicio <= :fim', 'a.data_fim >= :ini'];
$paramsA = [':ini' => $inicio, ':fim' => $fim];
if ($tipo !== '' && array_key_exists($tipo, agenda_tipos())) {
    $whereA[] = 'a.tipo = :tipo';
    $paramsA[':tipo'] = $tipo;
}
$stmtA = $pdo->prepare(
    'SELECT a.*, b.nome AS bairro_nome, l.nome AS localidade_nome, u.nome AS responsavel_nome
     FROM agenda_eventos a
     LEFT JOIN bairros b ON b.id = a.bairro_id
     LEFT JOIN localidades l ON l.id = a.localidade_id
     LEFT JOIN usuarios u ON u.id = a.responsavel_id
     WHERE ' . implode(' AND ', $whereA) . '
     ORDER BY a.data_inicio ASC, a.hora_inicio ASC'
);
$stmtA->execute($paramsA);
$tiposMeta = agenda_tipos();
foreach ($stmtA->fetchAll() as $r) {
    $t = (string)$r['tipo'];
    $eventos[] = [
        'origem'          => 'agenda',
        'id'              => (int)$r['id'],
        'titulo'          => $r['titulo'],
        'tipo'            => $t,
        'tipo_label'      => $tiposMeta[$t]['label'] ?? ucfirst($t),
        'cor'             => $tiposMeta[$t]['color'] ?? '#0F2942',
        'data_inicio'     => $r['data_inicio'],
        'hora_inicio'     => substr((string)$r['hora_inicio'], 0, 5),
        'data_fim'        => $r['data_fim'],
        'hora_fim'        => $r['hora_fim'] ? substr((string)$r['hora_fim'], 0, 5) : '',
        'bairro_id'       => $r['bairro_id'],
        'bairro_nome'     => $r['bairro_nome'],
        'localidade_id'   => $r['localidade_id'],
        'localidade_nome' => $r['localidade_nome'],
        'local_texto'     => $r['local_texto'],
        'latitude'        => $r['latitude'],
        'longitude'       => $r['longitude'],
        'responsavel_id'  => $r['responsavel_id'],
        'responsavel'     => $r['responsavel_nome'],
        'status'          => $r['status'],
        'descricao'       => $r['descricao'],
    ];
}

// 2. Visitas (quando filtro é vazio ou "visita")
if ($tipo === '' || $tipo === 'visita') {
    $stmtV = $pdo->prepare(
        'SELECT v.*, b.nome AS bairro_nome, l.nome AS localidade_nome, u.nome AS responsavel_nome
         FROM visitas v
         INNER JOIN bairros b ON b.id = v.bairro_id
         LEFT JOIN localidades l ON l.id = v.localidade_id
         LEFT JOIN usuarios u ON u.id = v.responsavel_id
         WHERE v.data_visita BETWEEN :ini AND :fim
         ORDER BY v.data_visita ASC, v.horario ASC'
    );
    $stmtV->execute([':ini' => $inicio, ':fim' => $fim]);
    foreach ($stmtV->fetchAll() as $v) {
        $eventos[] = [
            'origem'          => 'visita',
            'id'              => (int)$v['id'],
            'titulo'          => '[Visita] ' . $v['tipo_atividade'],
            'tipo'            => 'visita',
            'tipo_label'      => 'Visita de Campo',
            'cor'             => '#0D7C66',
            'data_inicio'     => $v['data_visita'],
            'hora_inicio'     => substr((string)$v['horario'], 0, 5),
            'data_fim'        => $v['data_visita'],
            'hora_fim'        => '',
            'bairro_id'       => $v['bairro_id'],
            'bairro_nome'     => $v['bairro_nome'],
            'localidade_id'   => $v['localidade_id'],
            'localidade_nome' => $v['localidade_nome'],
            'local_texto'     => '',
            'latitude'        => $v['latitude'],
            'longitude'       => $v['longitude'],
            'responsavel_id'  => $v['responsavel_id'],
            'responsavel'     => $v['responsavel_nome'],
            'status'          => $v['status'],
            'descricao'       => $v['descricao'],
        ];
    }
}

usort($eventos, static fn(array $a, array $b): int => strcmp($a['data_inicio'] . $a['hora_inicio'], $b['data_inicio'] . $b['hora_inicio']));

json_response(['ok' => true, 'eventos' => $eventos]);
