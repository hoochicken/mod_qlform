<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailerInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Files;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Base class: provides a mocked site application and a language that returns the keys.
 */
abstract class QlformTestCase extends TestCase
{
    /** application config values returned by $app->get() */
    protected array $config = [
        'mailfrom' => 'site@example.org',
        'sitename' => 'Test site',
        'captcha' => '',
        'db' => 'joomla',
        'dbprefix' => 'jos_',
        'tmp_path' => '/tmp',
    ];

    /** messages passed to $app->enqueueMessage() */
    protected array $enqueued = [];

    /** mails "sent" through the mailer factory: list of ['to' => [], 'subject' =>, 'body' =>, 'replyTo' =>, 'attachments' => []] */
    protected array $sentMails = [];

    /** set to false to let every mail fail */
    protected bool $mailSucceeds = true;

    protected CMSApplication&MockObject $app;
    protected Input $input;
    protected Dispatcher $dispatcher;

    protected function setUp(): void
    {
        $language = $this->createMock(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getPaths')->willReturn([]);
        $language->method('load')->willReturn(true);
        Factory::$language = $language;

        $this->dispatcher = new Dispatcher();
        $container = new Container();
        $formFactory = new FormFactory();
        $formFactory->setDatabase($this->createMock(DatabaseInterface::class));
        $container->set(FormFactoryInterface::class, $formFactory);
        $container->set(DispatcherInterface::class, $this->dispatcher);
        $container->set(MailerFactoryInterface::class, $this->mailerFactory());
        Factory::$container = $container;

        // no plugins: PluginHelper must not hit cache/database
        (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, []);

        $this->setRequest([]);
    }

    protected function tearDown(): void
    {
        Factory::$language = null;
        Factory::$application = null;
        Factory::$container = null;
        (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
    }

    private function mailerFactory(): MailerFactoryInterface
    {
        $factory = $this->createMock(MailerFactoryInterface::class);
        $factory->method('createMailer')->willReturnCallback(function () {
            $mail = ['to' => [], 'subject' => null, 'body' => null, 'replyTo' => null, 'sender' => null, 'attachments' => []];
            $mailer = $this->createMock(MailerInterface::class);
            $mailer->method('addRecipient')->willReturnCallback(function ($to) use (&$mail, $mailer) {
                $mail['to'][] = $to;
                return $mailer;
            });
            $mailer->method('setSubject')->willReturnCallback(function ($v) use (&$mail, $mailer) {
                $mail['subject'] = $v;
                return $mailer;
            });
            $mailer->method('setBody')->willReturnCallback(function ($v) use (&$mail, $mailer) {
                $mail['body'] = $v;
                return $mailer;
            });
            $mailer->method('setSender')->willReturnCallback(function ($v) use (&$mail, $mailer) {
                $mail['sender'] = $v;
                return $mailer;
            });
            $mailer->method('addReplyTo')->willReturnCallback(function ($v) use (&$mail, $mailer) {
                $mail['replyTo'] = $v;
                return $mailer;
            });
            $mailer->method('addAttachment')->willReturnCallback(function ($path, $name = '') use (&$mail, $mailer) {
                $mail['attachments'][] = $name;
                return $mailer;
            });
            $mailer->method('send')->willReturnCallback(function () use (&$mail) {
                if (!$this->mailSucceeds) {
                    throw new \RuntimeException('smtp down');
                }
                $this->sentMails[] = $mail;
                return true;
            });
            return $mailer;
        });
        return $factory;
    }

    /**
     * (re)create the application with the given request data
     *
     * @param array $post data for $_POST and the request input
     */
    protected function setRequest(array $post, array $get = []): void
    {
        $this->input = new Input(array_merge($get, $post));
        // sub inputs ($input->post etc.) are normally built from the superglobals
        (new \ReflectionProperty(Input::class, 'inputs'))->setValue($this->input, [
            'post' => new Input($post),
            'get' => new Input($get),
            'server' => new Input(['REMOTE_ADDR' => '192.168.10.20', 'HTTP_USER_AGENT' => 'phpunit']),
            'files' => new Files([]),
        ]);

        $this->enqueued = [];
        $app = $this->createMock(CMSApplication::class);
        $app->method('getInput')->willReturnCallback(fn () => $this->input);
        $app->method('get')->willReturnCallback(fn ($key, $default = null) => $this->config[$key] ?? $default);
        $app->method('getIdentity')->willReturn(new User());
        $app->method('getName')->willReturn('site');
        $app->method('getLanguage')->willReturnCallback(fn () => Factory::$language);
        $app->method('getDispatcher')->willReturnCallback(fn () => $this->dispatcher);
        $app->method('enqueueMessage')->willReturnCallback(function ($msg, $type = 'message') {
            $this->enqueued[] = [$msg, $type];
        });
        $this->app = $app;
        Factory::$application = $app;
    }

    /**
     * database double with a fluent query builder
     *
     * @param mixed $loadObject result of loadObject()
     * @param string[] $tables result of getTableList()
     * @param array<string, string[]> $columns table => column names, for getTableColumns()
     */
    protected function db($loadObject = null, array $tables = [], array $columns = []): DatabaseInterface&MockObject
    {
        $query = $this->createMock(QueryInterface::class);
        foreach (['select', 'from', 'where', 'whereIn', 'bind', 'order'] as $method) {
            $query->method($method)->willReturnSelf();
        }

        $db = $this->createMock(DatabaseInterface::class);
        $db->method('createQuery')->willReturn($query);
        $db->method('getQuery')->willReturn($query);
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('quote')->willReturnArgument(0);
        $db->method('setQuery')->willReturnSelf();
        $db->method('loadObject')->willReturn($loadObject);
        $db->method('getTableList')->willReturn($tables);
        $db->method('getTableColumns')->willReturnCallback(
            fn ($table) => array_fill_keys($columns[$table] ?? [], 'varchar')
        );
        return $db;
    }

    protected function params(array $params): Registry
    {
        return new Registry($params);
    }

    protected function module(int $id = 42): \stdClass
    {
        $module = new \stdClass();
        $module->id = $id;
        $module->module = 'mod_qlform';
        $module->title = 'Contact';
        $module->params = '{}';
        return $module;
    }

    /** the default form xml of the manifest (written with [ ]) */
    protected static function defaultXml(): string
    {
        $manifest = simplexml_load_file(__DIR__ . '/../../mod_qlform.xml');
        return (string) $manifest->xpath('//config//field[@name="xml"]')[0]['default'];
    }
}
