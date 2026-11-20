<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Database;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A database the form data is stored in
 */
interface FormDatabaseInterface
{
    /**
     * name of the database (for messages)
     */
    public function getDatabaseName(): string;

    /**
     * table prefix replacing #__
     */
    public function getPrefix(): string;

    /**
     * real table name of the given name (e.g. #__qlform => jos_qlform)
     */
    public function getTableName(string $table): string;

    public function tableExists(string $table): bool;

    /**
     * @return string[] column names of the table
     */
    public function getColumnNames(string $table): array;

    /**
     * insert a row
     *
     * @param array<string, mixed> $data column => value
     * @param string|null $uniqueIdColumn auto increment column, its new value is returned
     * @return mixed value of the unique id column after the insert, null without $uniqueIdColumn
     * @throws \RuntimeException on database errors
     */
    public function save(string $table, array $data, ?string $uniqueIdColumn = null): mixed;
}
