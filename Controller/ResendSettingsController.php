<?php

namespace Kanboard\Plugin\Resend\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Plugin\Resend\Model\ResendConfig;

/**
 * Admin-only Resend settings. The stored key is never rendered — only its
 * last four characters.
 */
class ResendSettingsController extends BaseController
{
    public function show(): void
    {
        $this->assertAdmin();
        $this->renderSettings();
    }

    private function renderSettings(?array $invalidSender = null): void
    {
        $config = new ResendConfig($this->container);
        $status = $config->status();
        $hasSettingsKit = in_array(
            ['template' => 'plugins/Harbor/Assets/js/kit-settings.js'],
            $this->hook->getListeners('template:layout:js'),
            true
        );

        $this->response->html($this->helper->layout->config('Resend:config/settings', [
            'title'          => t('Settings') . ' &gt; ' . t('Resend'),
            'masked_key'     => $config->maskedKey(),
            'key_source'     => $status['api_key'],
            'from_address'   => $invalidSender['from_address'] ?? $config->fromAddress(),
            'from_name'      => $invalidSender['from_name'] ?? $config->fromName(),
            'address_error'  => $invalidSender === null ? '' : t('The from address is not a valid email address.'),
            'is_active'      => $status['active_transport'] === 'resend',
            'mail_config_ui' => ! $status['transport_locked'],
            'has_settings_kit' => $hasSettingsKit,
        ]), $invalidSender === null ? 200 : 422);
    }

    public function save(): void
    {
        $this->assertAdmin();

        // getValues() validates and consumes the single-use CSRF token: call it once.
        $values = $this->request->getValues();
        if ($values === []) {
            throw new AccessForbiddenException();
        }

        $fromAddress = trim((string) ($values['from_address'] ?? ''));
        $fromName = (string) ($values['from_name'] ?? '');
        if ($fromAddress !== '' && filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
            $this->renderSettings(['from_address' => $fromAddress, 'from_name' => $fromName]);
            return;
        }

        $saved = (new ResendConfig($this->container))->save(
            (string) ($values['api_key'] ?? ''),
            ($values['api_key_remove'] ?? $values['remove_key'] ?? '') === '1',
            $fromAddress,
            $fromName
        );

        if ($saved) {
            $this->flash->success(t('Resend settings saved.'));
        } else {
            $this->flash->failure(t('Unable to save the Resend settings.'));
        }

        $this->response->redirect($this->helper->url->to('ResendSettingsController', 'show', ['plugin' => 'Resend']));
    }

    private function assertAdmin(): void
    {
        if (! $this->userSession->isAdmin()) {
            throw new AccessForbiddenException();
        }
    }
}
