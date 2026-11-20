<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Database;

use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Stores form data in another database (module settings "external database").
 * The connection is opened on first use.
 */
class ExternalFormDatabase extends FormDatabase
{
    private ?DatabaseInterface $connection = null;
    private DatabaseFactory $factory;

    public function __construct(DbConfig $config, ?DatabaseFactory $factory = null)
    {
        $this->config = $config;
        $this->factory = $factory ?? new DatabaseFactory();
    }

    public function getDatabase(): DatabaseInterface
    {
        return $this->connection ??= $this->factory->getDriver($this->config->driver, $this->config->toDriverOptions());
    }
}
