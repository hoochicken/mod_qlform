<?php
/**
 * @package        mod_qlform
 * @copyright    Copyright (C) 2026 ql.de All rights reserved.
 * @author        Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Site\Message;

use QlformNamespace\Module\Qlform\Site\Database\FormDatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class JmessageSender
{

    private FormDatabaseInterface $db;

    /**
     * method for mailing using JoomlaMailer
     *
     * @param $db
     */
    public function __construct(FormDatabaseInterface $db)
    {
        $this->db = $db;
    }

    /**
     * method for mailing using JoomlaMailer
     *
     * @param array $data post data from form
     *
     * @return  bool  True on success, false on failure
     */
    public function save(array $data): bool
    {
        $this->db->save('#__messages', $data);
        return true;
    }

    /**
     * method for mailing using JoomlaMailer
     *
     * @param integer $recipient
     * @param integer $sender
     * @param string $subject for mail
     * @param string $message
     * @return  bool  True on success, false on failure
     */
    public function saveData(int $recipient, int $sender, string $subject, string $message): bool
    {
        $this->save($this->getData($recipient, $sender, $subject, $message));
        return true;
    }

    /**
     * method to generate headline and body of mail
     *
     * @param $recipient
     * @param $sender
     * @param string $subject
     * @param $message
     * @return array
     */
    public function getData(int $recipient, int $sender, string $subject, string $message): array
    {
        $data = [];
        $data['user_id_from'] = $sender;
        $data['user_id_to'] = $recipient;
        $data['subject'] = $subject;
        $data['message'] = $message;
        $data['state'] = 0;
        $data['date_time'] = date('Y-m-d H:i:s');
        $data['priority'] = 0;
        return $data;
    }

    /**
     * Method to check validation of e-mail address
     *
     * @param string $str would-email address
     * @return  bool    true on success; false on failure
     */
    public function getDataAsString(array $data, string $strtype = 'html', string $separator = '#'): string
    {
        switch ($strtype) {
            case 'bare':
                $data = $this->subarrayToJson($data);
                $str = '';
                foreach ($data as $k => $v) $str .= '<div><strong>' . $k . '</strong></div><div>' . $v . '</div><p />';
                break;
            case 'implode':
                $str = $this->getImplode($data, $separator);
                break;
            case 'dump':
                $str = $this->dump($data);
                break;
            case 'serialize':
                $str = $this->getSerialize($data);
                break;
            case 'html':
                $str = $this->getHtml($data);
                break;
            case 'json':
            default :
                $str = json_encode($data);
                break;
        }
        return $str;
    }

    public function getSubject(string $subject, array $data, string $subject2): string
    {
        $arr = explode(',', $subject2);
        if (!is_array($arr) || 0 == count($arr)) return $subject;
        foreach ($arr as $k => $v) if (isset($data[trim($v)])) {
            $v = trim($v);
            if (isset($data[$v]) && is_string($data[$v]['data'])) {
                $subject .= ' - ' . $data[$v]['data'];
            }
            else {
                $subject .= ' - ' . json_encode($data[$v]);
            }
        }
        return $subject;
    }

    /**
     * method to turn subarray into string via json_encode
     *
     * @param array $array multidimensional array
     * @return string $array array containing subarray as jsonified strings
     */
    private function getHtml(array $array): string
    {
        $arr = [];
        $separator = '<br />';
        foreach ($array as $k => $v) {
            $arr[] = '<strong>' . $v['label'] . '</strong>';
            $arr[] = $v['data'] . $separator;
        }
        return implode($separator, $arr);
    }

    /**
     * method to turn subarray into string via json_encode
     *
     * @param array $array multidimensional array
     * @param $separator
     * @return string $array array containing subarray as jsonified strings
     */
    private function getImplode(array $array, string $separator): string
    {
        $arr = [];
        foreach ($array as $k => $v) {
            $arr[] = $v['label'] . $separator . $v['data'];
        }
        $str = implode($separator, $arr);
        return $str;
    }

    /**
     * method to turn subarray into string via json_encode
     *
     * @param array $array multidimensional array
     * @return array $array array containing subarray as jsonified strings
     */
    private function getSerialize(array $array): string
    {
        foreach ($array as $k => $v) {
            unset($array[$k]['name']);
        }
        return serialize($array);
    }

    /**
     * method to turn subarray into string via json_encode
     *
     * @param array $array multidimensional array
     * @return array $array array containing subarray as jsonified strings
     */
    private function subarrayToJson(array $array): array
    {
        if (is_array($array)) {
            foreach ($array as $k => $v) {
                if (is_array($v)) $array[$k] = json_encode($v);
            }
        }
        return $array;
    }

    /**
     * method to turn content vor array or object to string
     * that the developer of this module could never have guessed
     *
     * @param mixed $variable at your service
     */
    private function dump(array $data, string $type = 'var_dump'): string
    {
        foreach ($data as $k => $v) {
            unset($data[$k]['name']);
        }
        if ('var_dump' == $type) {
            ob_start();
            var_dump($data);
            $str_data = ob_get_contents();
            ob_end_clean();
        } elseif ('foreachstring' == $type) {
            $str_data = '';
            foreach ($data as $k => $v) {
                $str_data .= 'col[' . $v['label'] . ']=>' . $v['data'] . '<br />';
            }
        }
        return $str_data;
    }
}