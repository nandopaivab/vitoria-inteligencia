<?php
declare(strict_types=1);

/**
 * Atualização automática e idempotente do schema v2.0 para instalações existentes no Plesk.
 * Garante que após um git pull as novas tabelas e permissões sejam criadas sem perda de dados.
 */

function import_vitoria_equipamentos_pmv(?int $userId = null): int
{
    $jsonFile = SGT_ROOT . '/install/vitoria_equipamentos.json';
    if (!is_file($jsonFile)) {
        return 0;
    }

    $items = json_decode((string)file_get_contents($jsonFile), true);
    if (!is_array($items) || empty($items)) {
        return 0;
    }

    $pdo = db();

    // Mapear bairros existentes (lowercase -> id)
    $bairroMap = [];
    foreach ($pdo->query('SELECT id, nome FROM bairros')->fetchAll() as $b) {
        $bairroMap[mb_strtolower(trim((string)$b['nome']), 'UTF-8')] = (int)$b['id'];
    }
    if (empty($bairroMap)) {
        return 0;
    }

    // Evitar duplicidades em reimportações
    $existing = [];
    foreach ($pdo->query('SELECT bairro_id, nome FROM localidades')->fetchAll() as $ex) {
        $k = (int)$ex['bairro_id'] . '|' . mb_strtolower(trim((string)$ex['nome']), 'UTF-8');
        $existing[$k] = true;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO localidades (bairro_id, nome, tipo, endereco, ponto_referencia, latitude, longitude, observacoes, ativo, criado_por)
         VALUES (:bid, :nome, :tipo, :end, :ref, :lat, :lng, :obs, 1, :uid)'
    );

    $inserted = 0;
    $pdo->beginTransaction();
    try {
        foreach ($items as $it) {
            $bKey = mb_strtolower(trim((string)($it['bairro'] ?? '')), 'UTF-8');
            $bid = $bairroMap[$bKey] ?? 0;
            $nome = trim((string)($it['nome'] ?? ''));
            if ($bid <= 0 || $nome === '') {
                continue;
            }
            $dedup = $bid . '|' . mb_strtolower($nome, 'UTF-8');
            if (isset($existing[$dedup])) {
                continue;
            }
            $stmt->execute([
                ':bid'  => $bid,
                ':nome' => $nome,
                ':tipo' => (string)($it['tipo'] ?? 'Equipamento Público'),
                ':end'  => $it['endereco'] ?? null,
                ':ref'  => $it['ponto_referencia'] ?? null,
                ':lat'  => $it['lat'] ?? null,
                ':lng'  => $it['lng'] ?? null,
                ':obs'  => $it['obs'] ?? 'Fonte: GeoWeb PMV',
                ':uid'  => $userId,
            ]);
            $existing[$dedup] = true;
            $inserted++;
        }
        $pdo->commit();
    } catch (Throwable) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return 0;
    }

    return $inserted;
}

function ensure_v2_schema(bool $force = false): bool
{
    if (!sgt_is_installed()) {
        return false;
    }
    if (!$force && !empty($_SESSION['_sgt_v2_2_schema_ok'])) {
        return true;
    }

    try {
        $pdo = db();
        // Checagem rápida: cria tabelas/permissões v2 caso ainda não existam
        $check = $pdo->query("SHOW TABLES LIKE 'voluntario_tarefas'")->fetchColumn();
        $permCheck = $check ? (int)$pdo->query("SELECT COUNT(*) FROM perfil_permissoes WHERE modulo = 'comunicacao'")->fetchColumn() : 0;

        if (!$check || $permCheck < 4 || $force) {
            $sqlFile = SGT_ROOT . '/install/migration_v2.sql';
            if (is_file($sqlFile)) {
                $sqlRaw = (string)file_get_contents($sqlFile);
                $lines = preg_split('/\R/', $sqlRaw) ?: [];
                $buffer = '';
                foreach ($lines as $line) {
                    $trim = trim($line);
                    if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '#')) {
                        continue;
                    }
                    $buffer .= $line . "\n";
                    if (str_ends_with($trim, ';')) {
                        $pdo->exec($buffer);
                        $buffer = '';
                    }
                }
                if (trim($buffer) !== '') {
                    $pdo->exec($buffer);
                }
            }
        }

        // Completar automaticamente a malha oficial de Vitória/ES (ex.: Santa Tereza e demais bairros PMV)
        // somente se a base já utilizar a malha oficial de Vitória/ES
        $hasVitoria = (int)$pdo->query("SELECT COUNT(*) FROM bairros WHERE nome = 'Jardim Camburi'")->fetchColumn();
        $hasSantaTereza = (int)$pdo->query("SELECT COUNT(*) FROM bairros WHERE nome = 'Santa Tereza'")->fetchColumn();
        if ($hasVitoria > 0 && $hasSantaTereza === 0 && is_file(SGT_ROOT . '/install/vitoria_bairros.php')) {
            $lista = require SGT_ROOT . '/install/vitoria_bairros.php';
            $stmtB = $pdo->prepare(
                'INSERT IGNORE INTO bairros (nome, regiao_administrativa, latitude, longitude, ativo)
                 VALUES (:n, :r, :lat, :lng, 1)'
            );
            foreach ($lista as $b) {
                $stmtB->execute([
                    ':n' => $b['nome'], ':r' => $b['regiao'], ':lat' => $b['lat'], ':lng' => $b['lng'],
                ]);
            }
        }

        // Carregar equipamentos públicos oficiais da PMV (GeoWeb) se a base usar Vitória/ES e ainda não tiver sido carregada
        if ($hasVitoria > 0) {
            $hasEquip = (int)$pdo->query("SELECT COUNT(*) FROM localidades WHERE observacoes LIKE 'Fonte: GeoWeb PMV%'")->fetchColumn();
            if ($hasEquip === 0) {
                import_vitoria_equipamentos_pmv(null);
            }
        }

        $_SESSION['_sgt_v2_2_schema_ok'] = true;
        return true;
    } catch (Throwable) {
        return false;
    }
}
