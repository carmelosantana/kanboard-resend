<?php

namespace Kanboard\Plugin\Resend;

use Kanboard\Core\Plugin\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Resend\Transport\Resend;

/**
 * Resend — sends Kanboard email through the Resend HTTP API.
 *
 * Registers the "resend" mail transport (it then appears in Settings → Email)
 * and an admin-only settings page. See docs/superpowers/specs/2026-11-18-resend-design.md.
 */
class Plugin extends Base
{
    public const VERSION = '1.2.0';

    public function initialize(): void
    {
        $this->emailClient->setTransport('resend', Resend::class);

        $this->hook->on('template:config:sidebar', ['template' => 'Resend:config/sidebar']);
        $this->hook->on('kit:modules', static fn (string $controller, ?string $plugin): array =>
            $controller === 'ResendSettingsController' && $plugin === 'Resend' ? ['settings'] : []
        );

        $this->applicationAccessMap->add('ResendSettingsController', ['show', 'save'], Role::APP_ADMIN);

        $this->route->addRoute('resend/settings', 'ResendSettingsController', 'show', 'Resend');
        $this->route->addRoute('resend/save', 'ResendSettingsController', 'save', 'Resend');
    }

    /** Called by McpServer when it is installed; see mcp-tools.json. */
    public function getMcpHandlers(): array
    {
        return ['checkStatus' => (new Model\McpStatus($this->container))->checkStatus(...)];
    }

    public function getPluginName(): string
    {
        return 'Resend';
    }

    public function getPluginDescription(): string
    {
        return t('Send all Kanboard email through the Resend HTTP API.');
    }

    public function getPluginAuthor(): string
    {
        return 'Carmelo Santana';
    }

    public function getPluginVersion(): string
    {
        return self::VERSION;
    }

    public function getPluginHomepage(): string
    {
        return 'https://github.com/carmelosantana/kanboard-resend';
    }

    public function getCompatibleVersion(): string
    {
        return '>=1.2.47';
    }
}
