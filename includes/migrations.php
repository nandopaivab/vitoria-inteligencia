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
    if (!$force && !empty($_SESSION['_sgt_v2_schema_ok'])) {
        return true;
    }

    try {
        $pdo = db();
        // Checagem rápida: se a tabela final já existe e permissões estão gravadas, encerra sem reexecutar DDL
        $check = $pdo->query("SHOW TABLES LIKE 'voluntario_tarefas'")->fetchColumn();
        if ($check && !$force) {
            $permCheck = (int)$pdo->query("SELECT COUNT(*) FROM perfil_permissoes WHERE modulo = 'comunicacao'")->fetchColumn();
            if ($permCheck >= 4) {
                $_SESSION['_sgt_v2_schema_ok'] = true;
                return true;
            }
        }

        $sqlFile = SGT_ROOT . '/install/migration_v2.sql';
        if (!is_file($sqlFile)) {
            return false;
        }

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

        $_SESSION['_sgt_v2_schema_ok'] = true;
        return true;
    } catch (Throwable) {
        return false;
    }
}
