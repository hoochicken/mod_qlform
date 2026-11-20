<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace QlformNamespace\Module\Qlform\Site\Helper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class modQlformDatabaseExternal extends modQlformDatabase
{
    private $params;
    private ?DatabaseInterface $dbExternal = null;

    /**
     * Method for construction darabase params
     *
     * @param $db
     * @param $params
     */
    function __construct(DatabaseDriver $db, ?array $params = null)
    {
        $this->params = $params;
        parent::__construct($db);
    }

    /**
     * Method for construction darabase params
     *
     * @return  DatabaseInterface
     */
    function getDatabase(): DatabaseDriver
    {
        if (null === $this->dbExternal) {
            $options = $this->params;
            $driver = (string)($options['driver'] ?? '') ?: 'mysqli';
            // legacy option value "postgre" => Joomla 6 driver name "pgsql"
            if ('postgre' === $driver) {
                $driver = 'pgsql';
            }
            $options['driver'] = $driver;
            $this->dbExternal = (new DatabaseFactory())->getDriver($driver, $options);
        }
        return $this->dbExternal;
    }

    /**
     * Method for getting Joomla! database name
     *
     * @return  string database name
     *
     */
    function getDatabaseName(): string
    {
        return $this->params['database'];
    }

    /**
     * Method for getting Joomla! prefix name
     *
     * @return  string database name
     *
     */
    function getPrefix(): string
    {
        return $this->params['prefix'];
    }

    /**
     * Method for getting Joomla! database name
     *
     * @return  string database name
     *
     */
    function getTableName($table): string
    {
        return $table;
    }
}