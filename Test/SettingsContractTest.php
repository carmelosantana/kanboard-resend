<?php

require_once __DIR__ . '/ResendSettingsControllerTest.php';

use Kanboard\Plugin\Resend\Model\ResendConfig;
use Kanboard\Plugin\Resend\Plugin;

class SettingsContractTest extends ResendSettingsTestCase
{
    public function testSettingsPageFollowsSplitContractWithoutHarbor(): void
    {
        $this->seed([ResendConfig::KEY => 're_masked1234', 'mail_transport' => 'resend']);
        $this->show();
        $document = \Dom\HTMLDocument::createFromString($this->html, LIBXML_NOERROR);
        $pages = $document->querySelectorAll('[data-slot="settings-page"]');
        $this->assertCount(1, $pages);
        $page = $pages->item(0);
        $this->assertSame('split', $page->getAttribute('data-layout'));
        $this->assertNotNull($page->querySelector('[data-slot="settings-intro"] [data-slot="pill"][data-tone="success"]'));

        $forms = $document->querySelectorAll('form');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertTrue($page->contains($form));
        $this->assertTrue($form->hasAttribute('data-settings-form'));
        $bars = $document->querySelectorAll('[data-slot="save-bar"]');
        $this->assertCount(1, $bars);
        $bar = $bars->item(0);
        $this->assertTrue($form->contains($bar));
        $this->assertTrue($bar->classList->contains('form-actions'));
        $submit = $bar->querySelector('button[type="submit"]');
        $this->assertNotNull($submit);
        $this->assertSame('Save', trim($submit->textContent));

        $sections = $form->querySelectorAll('[data-slot="settings-section"] > header > h3');
        $this->assertCount(2, $sections);
        $this->assertSame('API key', trim($sections->item(0)->textContent));
        $this->assertSame('Sender', trim($sections->item(1)->textContent));
        $settings = $form->querySelectorAll('[data-slot="setting"]');
        $this->assertCount(3, $settings);
        foreach ($settings as $index => $setting) {
            $description = $setting->querySelector('[data-part="desc"].form-help');
            $this->assertNotNull($description);
            $this->assertNotSame('', trim($description->textContent));
            $this->assertSame(['lg', 'md', 'md'][$index], $setting->getAttribute('data-width'));
        }

        foreach ($document->querySelectorAll('label[for]') as $label) {
            $id = $label->getAttribute('for');
            $this->assertNotNull($document->getElementById($id), 'Missing control for label targeting ' . $id);
        }
        $this->assertCount(0, $document->querySelectorAll('[style]'));
        $this->assertCount(0, $form->querySelectorAll('[data-slot="test-action"]'));
        $this->assertNotNull($form->querySelector('[data-slot="secret"][data-state="stored"] input[type="checkbox"][name="api_key_remove"]'));
        $this->assertNull($form->querySelector('[data-slot="secret"] [data-collapsed]'));
    }

    public function testStoredKeyUsesHarborSecretActionsWhenSettingsKitIsAvailable(): void
    {
        $this->container['hook']->on('template:layout:js', ['template' => 'plugins/Harbor/Assets/js/kit-settings.js']);
        $this->seed([ResendConfig::KEY => 're_masked1234']);
        $this->show();

        $document = \Dom\HTMLDocument::createFromString($this->html, LIBXML_NOERROR);
        $secret = $document->querySelector('[data-slot="secret"][data-state="stored"]');
        $this->assertNotNull($secret);
        foreach (['replace', 'remove', 'reveal'] as $action) {
            $this->assertNotNull($secret->querySelector('button[type="button"][data-action="' . $action . '"]'));
        }
        $this->assertNotNull($secret->querySelector('[data-part="entry"][data-collapsed] input[type="password"]'));
        $this->assertNotNull($secret->querySelector('input[type="hidden"][name="api_key_remove"][value="0"]'));
    }

    public function testSettingsModuleIsRequestedOnlyForResendSettings(): void
    {
        (new Plugin($this->container))->initialize();
        $hook = $this->container['hook'];
        $modules = [];
        $this->assertSame(['settings'], $hook->merge('kit:modules', $modules, ['ResendSettingsController', 'Resend']));
        $modules = [];
        $this->assertSame([], $hook->merge('kit:modules', $modules, ['ResendSettingsController', null]));
        $this->assertSame([], $hook->merge('kit:modules', $modules, ['ConfigController', 'Resend']));
    }
}
