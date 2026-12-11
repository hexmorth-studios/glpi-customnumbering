<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Customnumbering;

use DBmysql;
use Glpi\Exception\Database\QueryException;
use mysqli_sql_exception;

final class TransactionState
{
    public static function isIdle(DBmysql $db): bool
    {
        if ($db->getVersionAndServer()['server'] === 'MariaDB') {
            return (string) ($db->doQuery('SELECT @@in_transaction')->fetch_row()[0] ?? '') === '0';
        }

        if ((string) ($db->doQuery('SELECT @@autocommit')->fetch_row()[0] ?? '') !== '1') {
            return false;
        }

        // MySQL discards a savepoint created outside an explicit transaction in autocommit mode.
        $savepoint = 'cn_probe_' . bin2hex(random_bytes(8));
        $db->doQuery("SAVEPOINT $savepoint");
        try {
            $db->doQuery("RELEASE SAVEPOINT $savepoint");
        } catch (QueryException | mysqli_sql_exception $error) {
            $diagnostic = $db->doQuery('SHOW WARNINGS LIMIT 1')->fetch_assoc();
            if (($diagnostic['Level'] ?? null) === 'Error' && (int) ($diagnostic['Code'] ?? 0) === 1305) {
                return true;
            }
            throw $error;
        }
        return false;
    }
}
