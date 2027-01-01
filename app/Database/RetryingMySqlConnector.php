<?php

namespace App\Database;

use Illuminate\Database\Connectors\MySqlConnector;
use PDOException;

/**
 * The live database sometimes refuses a new connection for a moment (too many at once, or not reachable).
 * Waiting briefly and trying again lets the page open instead of showing error 500.
 * Only opening the connection is repeated, never a query. Copied in the website and the admin: keep in step.
 */
class RetryingMySqlConnector extends MySqlConnector
{
    /** Pauses before each new try, in milliseconds. */
    private const PAUSES = [150, 400];

    /** 1040 and 1203: too many connections. 1226: limit of this database user. 2002, 2003, 2006: not reachable. */
    private const TEMPORARY = [1040, 1203, 1226, 2002, 2003, 2006];

    public function createConnection($dsn, array $config, array $options)
    {
        foreach (self::PAUSES as $pause) {
            try {
                return parent::createConnection($dsn, $config, $options);
            } catch (PDOException $exception) {
                if (! self::isTemporary($exception)) {
                    throw $exception;
                }

                usleep($pause * 1000);
            }
        }

        return parent::createConnection($dsn, $config, $options);
    }

    public static function isTemporary(PDOException $exception): bool
    {
        $code = (int) ($exception->errorInfo[1] ?? 0);

        if ($code === 0 && preg_match('/\[(\d{4})\]/', $exception->getMessage(), $match)) {
            $code = (int) $match[1];
        }

        return in_array($code, self::TEMPORARY, true);
    }
}
