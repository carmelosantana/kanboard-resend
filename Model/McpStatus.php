<?php

namespace Kanboard\Plugin\Resend\Model;

use JsonRPC\Exception\AccessDeniedException;
use Kanboard\Core\Base;

/** The settings page's facts for McpServer, which has already signed the caller in. Sends and writes nothing. */
class McpStatus extends Base
{
    public function checkStatus(array $args): array
    {
        if (! $this->userSession->isLogged() || ! $this->userSession->isAdmin()) {
            throw new AccessDeniedException();
        }

        return (new ResendConfig($this->container))->status() + [
            'settings_url' => $this->helper->url->to('ResendSettingsController', 'show', ['plugin' => 'Resend'], '', true),
            'note' => 'Configuration only. No request was sent to Resend.',
        ];
    }
}
