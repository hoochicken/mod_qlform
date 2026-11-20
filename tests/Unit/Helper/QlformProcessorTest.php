<?php

/**
 * @package        mod_qlform
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace QlformNamespace\Module\Qlform\Tests\Unit\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use QlformNamespace\Module\Qlform\Site\Helper\QlformProcessor;
use QlformNamespace\Module\Qlform\Tests\Unit\QlformTestCase;

#[CoversClass(QlformProcessor::class)]
final class QlformProcessorTest extends QlformTestCase
{
    private function processor(array $params = []): QlformProcessor
    {
        $processor = new QlformProcessor($this->params($params), $this->module(), $this->db());
        $processor->formControl = 'jform';
        return $processor;
    }

    public function testTransformTextTurnsBracketsIntoXml(): void
    {
        $xml = $this->processor()->transformText(self::defaultXml());

        $this->assertStringStartsWith('<form>', $xml);
        $this->assertInstanceOf(\SimpleXMLElement::class, simplexml_load_string($xml));
    }

    public function testAdditionalFieldsAreAddedAsOwnFieldset(): void
    {
        $processor = $this->processor(['user_id' => 1, 'todoSendcopy' => 1, 'sendcopyType' => 3]);
        $processor->createAdditionalFields();

        $this->assertSame(['user_id', 'sendcopy'], array_column($processor->arrFields, 'name'));

        $xml = simplexml_load_string($processor->addFieldsToXml($processor->transformText(self::defaultXml()), $processor->arrFields, 'additionalFields'));
        $this->assertInstanceOf(\SimpleXMLElement::class, $xml, 'xml broken after adding fields');
        $this->assertCount(1, $xml->xpath('//fieldset[@class="additionalFields"]/field[@name="user_id"][@type="hidden"]'));
        $this->assertCount(1, $xml->xpath('//fieldset[@class="additionalFields"]/field[@name="sendcopy"]'));
        $this->assertCount(1, $xml->xpath('//fieldset[@name="fieldset1"]/field[@name="email"]'), 'original fields must stay');
    }

    public function testAdditionalFieldsUntouchedWithoutFields(): void
    {
        $xml = '<form><fieldset name="a"><field name="x" /></fieldset></form>';
        $this->assertSame($xml, $this->processor()->addFieldsToXml($xml, []));
    }

    public function testArticleDataOnlyOnArticleView(): void
    {
        $this->setRequest([], ['option' => 'com_contact', 'view' => 'contact', 'id' => 3]);
        $processor = $this->processor(['article_id' => 1]);
        $processor->createAdditionalFields();

        $this->assertSame('', (string) $processor->arrFields[0]['default']);
    }

    public function testCleanArrayByString(): void
    {
        $this->assertSame(['a', 'b'], array_values($this->processor()->cleanArrayByString(" a \r\n\n b \n")));
        $this->assertSame([], $this->processor()->cleanArrayByString(''));
    }

    public function testEmailMapping(): void
    {
        $lines = ['sales:sales@example.org; boss@example.org', 'support:support@example.org', 'broken line', 'default@example.org'];
        $processor = $this->processor();

        $this->assertSame([
            'sales' => ['sales@example.org', 'boss@example.org'],
            'support' => ['support@example.org'],
        ], $processor->getEmailMapping($lines));

        $this->assertSame(['sales@example.org; boss@example.org', 'support@example.org', 'broken line', 'default@example.org'], $processor->getEmailAdressesFromMapping($lines));
    }

    public function testUnfoldByPretextSwitch(): void
    {
        $pretext = 'general ~~de~~ Hallo ~~en~~ Hello';

        $this->assertSame('Hallo', QlformProcessor::unfoldByPretextSwitch($pretext, 'de'));
        $this->assertSame('Hello', QlformProcessor::unfoldByPretextSwitch($pretext, 'en'));
        $this->assertSame($pretext, QlformProcessor::unfoldByPretextSwitch($pretext, 'fr'));
        $this->assertSame($pretext, QlformProcessor::unfoldByPretextSwitch($pretext, ''));
    }

    public function testReplacePlaceholdersAcceptsNonStrings(): void
    {
        $text = QlformProcessor::replacePlaceholders('Hi {{name}}, {{list}} {{count}} {{none}}', ['name' => 'Ann', 'list' => ['a', 'b'], 'count' => 3, 'none' => null]);

        $this->assertSame('Hi Ann, ["a","b"] 3 ', $text);
    }

    public function testPrepareMessagesReplacesPlaceholders(): void
    {
        $processor = $this->processor();
        $processor->arrMessages = [['str' => 'Thanks {{name}}'], ['str' => null]];
        $processor->prepareMessages(['name' => 'Ann']);

        $this->assertSame(['Thanks Ann', ''], array_column($processor->arrMessages, 'str'));
    }

    public function testPreparePretextReplacesFieldValues(): void
    {
        $text = $this->processor()->preparePretext('Dear {*name*}', ['name' => ['name' => 'name', 'label' => 'Name', 'data' => 'Ann']]);
        $this->assertSame("Dear Ann\n\n", $text);
    }

    public function testArrayHelpers(): void
    {
        $processor = $this->processor();

        $this->assertSame(['a' => '1', 'b' => '["x","y"]'], $processor->subarrayToJson(['a' => '1', 'b' => ['x', 'y']]));
        $this->assertSame([], $processor->subarrayToJson(null));
        $this->assertSame(['a' => 1, 'b' => 2], $processor->mergeSubarrays(['former' => ['a' => 1], 'jform' => ['b' => 2]], 'former', 'jform'));
        $this->assertFalse($processor->mergeSubarrays([], 'former', 'jform'));
        $this->assertSame(['a' => "say 'hi'"], $processor->stripQuotesInArrayValue(['a' => 'say "hi"']));
    }

    public function testCaptchaIsRemovedFromDataOnlyIfConfigured(): void
    {
        $this->assertFalse($this->processor()->isRemoveCaptchaFromData());
        $processor = $this->processor(['captcharemovefromdata' => 1]);
        $this->assertTrue($processor->isRemoveCaptchaFromData());
        $this->assertSame(['name' => 'Ann'], $processor->removeCaptchaFromData(['name' => 'Ann', 'captcha' => 'x']));
    }

    public function testServerDataIsAnonymized(): void
    {
        $processor = $this->processor();

        $this->assertSame('192.168.10.20', $processor->getServerData(0)['REMOTE_ADDR']);
        $this->assertSame('192.168.x.x', $processor->getServerData(1)['REMOTE_ADDR']);
    }

    public function testGetFieldsSkipsSpacers(): void
    {
        $xml = simplexml_load_string('<form><fieldset name="a"><field name="x" type="text"/><field name="s" type="spacer"/></fieldset><fieldset name="b"><field name="y" type="email"/></fieldset></form>');

        $this->assertSame(['x', 'y'], $this->processor()->getFields($xml));
        $this->assertSame([], $this->processor()->getFields(false));
    }

    public function testCompareTableToDataReportsDifferences(): void
    {
        $processor = $this->processor();
        $processor->compareTableToData(['name' => 0, 'email' => 1, 'id' => 2], $processor->transformText(self::defaultXml()), 1, 'jos_qlform', 0, 'joomla');

        // columns present in form AND table
        $this->assertEqualsCanonicalizing(['name', 'email'], array_keys($processor->arrClean));
        // subject + message missing in table, id missing in form
        $messages = array_column($processor->arrMessages, 'str');
        $this->assertSame('MOD_QLFORM_DBFORM_ERROR_TITLE', $messages[0]);
        $this->assertCount(2, array_keys($messages, 'MOD_QLFORM_DBFORM_ERROR_DATABASE'));
        $this->assertCount(1, array_keys($messages, 'MOD_QLFORM_DBFORM_ERROR_FORM'));
    }

    public function testMailParamsFallBackToSiteConfig(): void
    {
        $params = $this->processor(['emailsender' => 'email', 'emailreplyto' => 'email', 'emailsubject2' => 'subject,name', 'emailsubjectseparator' => ' - '])
            ->mailPrepareParams(['email' => 'ann@example.org', 'subject' => 'Hello', 'name' => 'Ann']);

        $this->assertSame('ann@example.org', $params['emailsender']);
        $this->assertSame('ann@example.org', $params['emailreplyto']);
        $this->assertSame(' - Hello - Ann', $params['emailsubject2']);

        $params = $this->processor(['emailsender' => 'email'])->mailPrepareParams(['email' => 'not an email']);
        $this->assertSame('site@example.org', $params['emailsender'], 'invalid sender must fall back to site mailfrom');
        $this->assertSame('site@example.org', $params['emailreplyto']);
    }

    public function testCaptchaDefault(): void
    {
        $this->assertSame(0, $this->processor(['captcha' => '0'])->captchaDefault(), 'captcha switched off');

        $this->assertSame(0, $this->processor([])->captchaDefault(), 'never saved: manifest default "0"');

        $processor = $this->processor(['captcha' => '']);
        $this->assertSame(0, $processor->captchaDefault(), 'use global captcha, but none configured globally');

        $this->config['captcha'] = 'recaptcha';
        $this->assertSame(1, $processor->captchaDefault(), 'use global captcha ("Use Default" saves "")');
        $this->assertSame('recaptcha', $processor->captchaToBeUsed);

        $processor = $this->processor(['captcha' => 'hcaptcha']);
        $this->assertSame(1, $processor->captchaDefault());
        $this->assertSame('hcaptcha', $processor->captchaToBeUsed);
    }

    public function testAddPlaceholderUsesLabelsAsHints(): void
    {
        $form = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('test', ['control' => 'jform']);
        $form->load('<form><fieldset name="a"><field name="name" type="text" label="Name" required="true"/><field name="note" type="text" label="Note"/></fieldset></form>');

        $form = $this->processor()->addPlaceholder($form);

        $this->assertSame('Name *', $form->getFieldAttribute('name', 'hint'));
        $this->assertSame('Note', $form->getFieldAttribute('note', 'hint'));
    }

    public function testMissingCustomClassIsReported(): void
    {
        $processor = $this->processor();
        $this->assertFalse($processor->doSomethingElse([], $this->module(), null));
        $this->assertStringContainsString('MOD_QLFORM_MSG_CLASSNOTFOUND', $processor->arrMessages[0]['str']);
    }
}
