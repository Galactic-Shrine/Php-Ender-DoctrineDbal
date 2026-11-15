<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineDbal;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

final class ConnectionFactory
{
    /** Explicit DBAL connection parameters; no credentials, schema changes or global registration.
     * @param array<string,mixed> $Parameters */
    public static function Create(array $Parameters, ?Configuration $Configuration = null): Connection
    {
        return DriverManager::getConnection($Parameters, $Configuration);
    }
}
