<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Database;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Stores form data in a database, by default the Joomla! database of this site
 */
class FormDatabase implements FormDatabaseInterface
{
    protected DbConfig $config;

    /**
     * @param DatabaseInterface $db connection to use
     * @param DbConfig|null $config name/prefix of that database; default: the site's configuration.php
     */
    public function __construct(protected DatabaseInterface $db, ?DbConfig $config = null)
    {
        $this->config = $config ?? DbConfig::fromApplication(Factory::getApplication());
    }

    public function getDatabase(): DatabaseInterface
    {
        return $this->db;
    }

    public function getConfig(): DbConfig
    {
        return $this->config;
    }

    public function getDatabaseName(): string
    {
        return $this->config->database;
    }

    public function getPrefix(): string
    {
        return $this->config->prefix;
    }

    public function getTableName(string $table): string
    {
        return str_starts_with($table, '#__')
            ? $this->getPrefix() . substr($table, 3)
            : $table;
    }

    public function tableExists(string $table): bool
    {
        return in_array($this->getTableName($table), $this->getDatabase()->getTableList(), true);
    }

    public function getColumnNames(string $table): array
    {
        return array_keys($this->getDatabase()->getTableColumns($this->getTableName($table)));
    }

    public function save(string $table, array $data, ?string $uniqueIdColumn = null): mixed
    {
        $row = (object) $data;
        $this->getDatabase()->insertObject($this->getTableName($table), $row, $uniqueIdColumn);

        return null === $uniqueIdColumn ? null : ($row->{$uniqueIdColumn} ?? null);
    }
}
