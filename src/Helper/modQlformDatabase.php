<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Helper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Mysqli\MysqliDriver;
use Joomla\Registry\Registry;

class modQlformDatabase
{

    protected $db;

    public function __construct(DatabaseDriver $db, ?array $params = null)
    {
        $this->db = $db;
    }

    /**
     * Method for getting database fields
     *
     * @return  DatabaseDriver
     */
    function getDatabase(): DatabaseDriver
    {
        return $this->db;
    }

    /**
     * Method for storing data to database
     *
     * @param string $table Name of table to save data in
     * @param array $data data to be stored
     *
     * @return  mixed A database resource if successful, FALSE if not.
     *
     */
    public function save(string $table, &$data, ?string $uniqueIdColumnName = null)
    {
        $db = $this->getDatabase();
        $data = $this->objectToArrayOrTheOtherWay($data);
        return $db->insertObject($table, $data, $uniqueIdColumnName);
    }

    /**
     * Method for getting database fields
     *
     * @param string $database database name
     * @param string $table Name of table to save data in
     *
     * @return array
     *
     */
    function getDatabaseFields(string $database, string $table)
    {
        $db = $this->getDatabase();
        $db->setQuery('SHOW COLUMNS FROM `' . $table . '` FROM `' . $database . '` ');
        return $db->loadObjectList();
    }

    /**
     * Method for checking if table exists
     *
     * @param string $database database name
     * @param string $table Name of table to save data in
     *
     * @return bool|string insert query
     */
    function tableExists($database, $table)
    {
        $db = $this->getDatabase();
        $db->setQuery('SHOW TABLES FROM `' . $database . '`');
        return in_array($table, $db->loadColumn(), true);
    }

    /**
     * Method for checking if database exists
     *
     * @param string $database database name
     *
     * @return  string insert query
     *
     */
    function databaseExists($database)
    {
        $db = $this->getDatabase();
        return true;
    }

    /**
     * Method for getting Joomla! table name
     *
     * @return  string table name
     *
     */
    function getTableName($table)
    {
        if (str_contains($table, '#__')) $table = $this->getPrefix() . substr($table, 3);
        return $table;
    }

    /**
     * Method for getting Joomla! database name
     *
     * @return  string database name
     *
     */
    function getDatabaseName()
    {
        return (string)Factory::getApplication()->get('db');
    }

    /**
     * Method for getting Joomla! prefix name
     *
     * @return  string database name
     *
     */
    function getPrefix()
    {
        return (string)Factory::getApplication()->get('dbprefix');
    }

    /**
     * Method to turn object to array with database fields
     *
     * @param string $database database name
     * @param string $table Name of table to save data in
     *
     * @return  string insert query
     *
     */
    function databaseFieldsObjectToArray($arrFields)
    {
        return array_flip(array_column((array)$arrFields, 'Field'));
    }

    /**
     * Method to turn object to array
     *
     * @param string $database database name
     * @param string $table Name of table to save data in
     *
     * @return  string insert query
     *
     */
    function objectToArrayOrTheOtherWay($input)
    {
        $output = $input;
        if (is_object($input)) {
            $output = [];
            foreach ($input as $k => $v) $output[$k] = $v;
        }
        if (is_array($input)) {
            $output = new \stdClass();
            foreach ($input as $k => $v) $output->$k = $v;
        }
        return $output;
    }
}