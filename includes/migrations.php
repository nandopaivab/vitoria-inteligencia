<?php
declare(strict_types=1);

/**
 * Atualização automática e idempotente do schema v2.0 para instalações existentes no Plesk.
 * Garante que após um git pull as novas tabelas e permissões sejam criadas sem perda de dados.
 */

function ensure_v2_schema(bool $force = false): bool
{
    if (!sgt_is_installed()) {
        return false;
    }
    if (!$force && !empty($_SESSION['_sgt_v2_1_schema_ok'])) {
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

        $_SESSION['_sgt_v2_1_schema_ok'] = true;
        return true;
    } catch (Throwable) {
        return false;
    }
}
