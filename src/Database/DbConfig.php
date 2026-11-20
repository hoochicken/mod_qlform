<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Database;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Connection data of a database (immutable)
 */
final class DbConfig
{
    public const DEFAULT_DRIVER = 'mysqli';

    public function __construct(
        public readonly string $driver = self::DEFAULT_DRIVER,
        public readonly string $host = 'localhost',
        public readonly string $user = '',
        public readonly string $password = '',
        public readonly string $database = '',
        public readonly string $prefix = '',
    ) {
    }

    /**
     * the "external database" settings of the module (params databaseexternal*)
     */
    public static function fromModuleParams(Registry $params): self
    {
        return new self(
            self::normalizeDriver((string) $params->get('databaseexternaldriver', '')),
            (string) $params->get('databaseexternalhost', 'localhost'),
            (string) $params->get('databaseexternaluser', ''),
            (string) $params->get('databaseexternalpassword', ''),
            (string) $params->get('databaseexternaldatabase', ''),
            (string) $params->get('databaseexternalprefix', ''),
        );
    }

    /**
     * the Joomla! database of this site (configuration.php)
     */
    public static function fromApplication(CMSApplicationInterface $app): self
    {
        return new self(
            self::normalizeDriver((string) $app->get('dbtype', '')),
            (string) $app->get('host', 'localhost'),
            (string) $app->get('user', ''),
            (string) $app->get('password', ''),
            (string) $app->get('db', ''),
            (string) $app->get('dbprefix', ''),
        );
    }

    /**
     * options as expected by Joomla\Database\DatabaseFactory::getDriver()
     */
    public function toDriverOptions(): array
    {
        return [
            'driver' => $this->driver,
            'host' => $this->host,
            'user' => $this->user,
            'password' => $this->password,
            'database' => $this->database,
            'prefix' => $this->prefix,
        ];
    }

    /**
     * never show the password in dumps / logs
     */
    public function __debugInfo(): array
    {
        return ['password' => '' === $this->password ? '' : '********'] + $this->toDriverOptions();
    }

    /**
     * legacy option value "postgre" => Joomla 6 driver name "pgsql", empty => mysqli
     */
    private static function normalizeDriver(string $driver): string
    {
        return match ($driver) {
            '' => self::DEFAULT_DRIVER,
            'postgre' => 'pgsql',
            default => $driver,
        };
    }
}
