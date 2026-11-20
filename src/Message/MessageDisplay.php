<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Message;



use Joomla\CMS\Factory;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class MessageDisplay
{

    public string $message = '';

    /**
     * Method for raising messages via Joomla!
     * @param array $arrMessages messages to be displayed
     */
    /**
     * @param array $arrMessages list of ['str' => message, 'warning' => 0|1]
     * @param int|string|null $type 0 none, 1 in module, 2 as Joomla! message, 3 both
     */
    public function __construct(array $arrMessages, int|string|null $type = 1)
    {
        $type = (int)$type;
        if (0 === count($arrMessages)) {
            return;
        }
        if (1 === $type || 3 === $type) {
            $this->getMessage($arrMessages);
        }
        if (2 === $type || 3 === $type) {
            $this->raiseJMessages($arrMessages);
        }
    }

    /**
     * Method for raising error via enqueueMessage
     * @param array $arrMessages errors to be raised
     */
    public function raiseJMessages(array $arrMessages): void
    {
        $app = Factory::getApplication();
        foreach ($arrMessages as $v) {
            if ('' === trim(strip_tags((string)($v['str'] ?? '')))) {
                continue;
            }
            $type = (isset($v['warning']) && 1 == $v['warning']) ? 'error' : 'message';
            $app->enqueueMessage($v['str'], $type);
        }
    }

    public function getMessage(array $arrMessages): string
    {
        $message = '';
        array_walk($arrMessages, function (&$item) {
            $item['html'] = (string)($item['str'] ?? '');
            // check, if html .. pretty hack, but ... well ... excuse me ...
            if (str_contains($item['html'], '<')) return;
            $item['html'] = '<p>' . $item['str'] . '</p>';
        });
        foreach ($arrMessages as $v) if (isset($v['html'])) $message .= $v['html'] . "\n";
        return $this->message = $message;
    }
}