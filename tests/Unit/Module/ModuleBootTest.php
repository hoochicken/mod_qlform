<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Boots the module like Joomla 6 does (services/provider.php) and renders it
 * through the Dispatcher: service provider -> dispatcher -> helper -> templates -> html.
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit\Module;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Extension\ModuleInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\HelperFactoryInterface;
use Joomla\CMS\HTML\Registry as HtmlRegistry;
use Joomla\CMS\Service\Provider\WebAssetRegistry as WebAssetRegistryProvider;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use QlformNamespace\Module\Qlform\Site\Dispatcher\Dispatcher;
use QlformNamespace\Module\Qlform\Site\Helper\QlformHelper;
use QlformNamespace\Module\Qlform\Tests\Unit\QlformTestCase;

#[CoversClass(Dispatcher::class)]
#[CoversClass(QlformHelper::class)]
final class ModuleBootTest extends QlformTestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private HtmlDocument $document;

    protected function setUp(): void
    {
        parent::setUp();

        $container = Factory::getContainer();
        $container->set(DatabaseInterface::class, $this->db());
        $container->set(HtmlRegistry::class, new HtmlRegistry());
        $container->registerServiceProvider(new WebAssetRegistryProvider());
        // a web request, used by Uri::base()
        $_SERVER['HTTP_HOST'] = 'www.example.org';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        // site configuration, used by Uri::base()
        $container->set('config', new \Joomla\Registry\Registry(['live_site' => 'http://www.example.org']));

        $this->document = new HtmlDocument(['webAssetManager' => new WebAssetManager($container->get('webassetregistry'))]);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']);
        parent::tearDown();
    }

    protected function setRequest(array $post, array $get = []): void
    {
        parent::setRequest($post, $get);

        $this->app->method('getDocument')->willReturnCallback(fn () => $this->document);
        $this->app->method('getTemplate')->willReturnCallback(
            fn ($params = false) => $params ? (object) ['template' => 'phpunit_no_template', 'parent' => '', 'params' => new \Joomla\Registry\Registry()] : 'phpunit_no_template'
        );
    }

    private function bootModule(): ModuleInterface
    {
        $provider = require self::ROOT . '/services/provider.php';
        $provider->register(Factory::getContainer());

        return Factory::getContainer()->get(ModuleInterface::class);
    }

    private function configuredModule(array $params): \stdClass
    {
        $module = parent::module();
        $module->params = json_encode(array_merge([
            'xml' => self::defaultXml(),
            'captcha' => '0',
            'messageType' => 1,
            'message' => 'Thank you',
            'submit' => 'Send',
            'hideform' => 0,
        ], $params));
        return $module;
    }

    private function render(array $params = []): string
    {
        // the templates are loaded from JPATH_BASE/modules/mod_qlform/tmpl: make sure that is this code
        foreach (glob(self::ROOT . '/tmpl/*.php') as $file) {
            $installed = JPATH_BASE . '/modules/mod_qlform/tmpl/' . basename($file);
            if (!is_file($installed) || md5_file($installed) !== md5_file($file)) {
                $this->markTestSkipped('JOOMLA_ROOT does not contain this working copy of mod_qlform (templates differ)');
            }
        }

        ob_start();
        try {
            $this->bootModule()->getDispatcher($this->configuredModule($params), $this->app)->dispatch();
        } finally {
            $html = ob_get_clean();
        }
        return $html;
    }

    public function testComAjaxFindsHelper(): void
    {
        $module = $this->bootModule();

        // com_ajax: index.php?option=com_ajax&module=qlform&method=recieveQlform
        $this->assertInstanceOf(HelperFactoryInterface::class, $module);
        $helper = $module->getHelper('QlformHelper');
        $this->assertInstanceOf(QlformHelper::class, $helper);
        $this->assertTrue(method_exists($helper, 'recieveQlformAjax'));
        $this->assertInstanceOf(DatabaseInterface::class, (new \ReflectionMethod($helper, 'getDatabase'))->invoke($helper), 'helper gets database injected');
    }

    public function testModuleUsesOwnDispatcher(): void
    {
        $this->assertInstanceOf(Dispatcher::class, $this->bootModule()->getDispatcher($this->configuredModule([]), $this->app));
    }

    public function testFormIsRendered(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('<form method="post"', $html);
        $this->assertStringContainsString('id="mod_qlform_42"', $html);
        foreach (['name', 'email', 'subject', 'message'] as $field) {
            $this->assertMatchesRegularExpression('/name="jform\[' . $field . '\]"/', $html, "field $field missing");
        }
        $this->assertMatchesRegularExpression('/<input[^>]+type="email"[^>]+name="jform\[email\]"/', $html);
        $this->assertMatchesRegularExpression('/<textarea[^>]+name="jform\[message\]"/', $html);
        $this->assertStringContainsString('<input name="formSent" type="hidden" value="1"/>', $html);
        $this->assertMatchesRegularExpression('#<button[^>]+type="submit">Send</button>#', $html);
        $this->assertStringNotContainsString('JabBerwOcky', $html, 'no honeypot unless configured');
    }

    public function testBootstrap5Markup(): void
    {
        $html = $this->render();

        $this->assertMatchesRegularExpression('/<div class="mb-3 control-group jform_name labelled/', $html);
        $this->assertMatchesRegularExpression('/<label[^>]+class="form-label[^"]*"[^>]*for="jform_name"|<label[^>]+for="jform_name"[^>]*class="form-label/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]+class="form-control/', $html, 'J6 field layouts');
        $this->assertMatchesRegularExpression('/<button class="btn btn-primary submit" type="submit">/', $html);
        foreach (['btn-large', 'control-label', 'form-horizontal', 'span12'] as $bootstrap2) {
            $this->assertStringNotContainsString($bootstrap2, $html, "Bootstrap 2 class $bootstrap2");
        }
    }

    public function testCheckboxLabelSitsInFormCheck(): void
    {
        $html = $this->render(['todoSendcopy' => 1, 'sendcopyType' => 1]);

        $this->assertMatchesRegularExpression('#<div class="form-check[^"]*">\s*<input[^>]+type="checkbox"[^>]+name="jform\[sendcopy\]".*?<label[^>]+class="form-check-label[^"]*"[^>]*>.*?</label>\s*</div>#s', $html);
    }

    public function testEmptyMessageBoxIsHiddenWithoutCss(): void
    {
        $html = $this->render(['ajax' => 1]);

        $this->assertMatchesRegularExpression('/<div class="qlform message alert alert-info" role="alert" aria-live="polite" hidden>/', $html);
    }

    public function testHoneypotIsHiddenAndNotAutofilled(): void
    {
        $html = $this->render(['honeypot' => 1]);

        $this->assertMatchesRegularExpression('#<div hidden aria-hidden="true" style="display:none;">\s*<input name="JabBerwOcky" type="text" value="" tabindex="-1" autocomplete="off"/>#', $html);
    }

    public function testOptionalHiddenInputs(): void
    {
        $html = $this->render(['honeypot' => 1, 'fieldModuleId' => 1, 'user_id' => 1]);

        $this->assertStringContainsString('name="JabBerwOcky"', $html);
        $this->assertStringContainsString('name="moduleId"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]+type="hidden"[^>]+name="jform\[user_id\]"/', $html);
    }

    public function testStylesheetIsUsed(): void
    {
        $this->render();
        $wam = $this->document->getWebAssetManager();

        $this->assertTrue($wam->isAssetActive('style', 'mod_qlform'));
        $this->assertSame('mod_qlform/qlform.css', $wam->getAsset('style', 'mod_qlform')->getUri(false));
        $this->assertFalse($wam->assetExists('script', 'mod_qlform'), 'no js without ajax');
    }

    public function testAjaxScriptAndUrlAreProvided(): void
    {
        $html = $this->render(['ajax' => 1]);
        $wam = $this->document->getWebAssetManager();

        $this->assertTrue($wam->isAssetActive('script', 'mod_qlform'));
        $this->assertContains('jquery', $wam->getAsset('script', 'mod_qlform')->getDependencies());
        $this->assertSame('http://www.example.org/index.php?option=com_ajax&module=qlform&method=recieveQlform&format=json', $this->document->getScriptOptions('mod_qlform')['ajaxUrl'], 'absolute url, works on SEF pages');
        $this->assertMatchesRegularExpression('/<button[^>]+class="[^"]*\bajax\b/', $html);
    }

    public function testSuccessfulPostShowsMessageAndHidesForm(): void
    {
        $this->setRequest(['formSent' => '1', 'jform' => ['name' => 'Ann', 'email' => 'ann@example.org', 'message' => 'Hello']]);
        $html = $this->render(['hideform' => 1, 'message' => 'Thank you']);

        $this->assertStringContainsString('<p>Thank you</p>', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    /** {{placeholders}} in messages are filled by the preprocessing class (method message()) only */
    public function testMessagePlaceholdersNeedPreprocessing(): void
    {
        $this->setRequest(['formSent' => '1', 'jform' => ['name' => 'Ann', 'email' => 'ann@example.org', 'message' => 'Hello']]);
        $this->assertStringContainsString('<p>Thank you {{name}}</p>', $this->render(['message' => 'Thank you {{name}}']));
    }

    public function testFailedPostShowsFormWithEnteredValues(): void
    {
        $this->setRequest(['formSent' => '1', 'jform' => ['name' => 'Ann', 'email' => 'broken']]);
        $html = $this->render(['hideform' => 1]);

        $this->assertStringContainsString('MOD_QLFORM_VALIDATION_FAILED', $html);
        $this->assertMatchesRegularExpression('/name="jform\[name\]"[^>]*value="Ann"/', $html);
    }
}
