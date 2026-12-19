<?php

namespace Kanboard\Plugin\Resend\Model;

use Kanboard\Core\Base;

/**
 * Resend settings and API-key resolution.
 *
 * Values live in Kanboard's settings table. The key is resolved stored-first,
 * then the RESEND_API_KEY env var, and is only ever displayed masked.
 */
class ResendConfig extends Base
{
    public const KEY = 'resend_api_key';
    public const FROM_ADDRESS = 'resend_from_address';
    public const FROM_NAME = 'resend_from_name';
    public const DEFAULT_URL = 'https://api.resend.com';

    public function apiKey(): string
    {
        $stored = $this->storedKey();
        if ($stored !== '') {
            return $stored;
        }

        return trim((string) getenv('RESEND_API_KEY'));
    }

    public function keySource(): string
    {
        if ($this->storedKey() !== '') {
            return 'stored';
        }

        return trim((string) getenv('RESEND_API_KEY')) !== '' ? 'env' : 'none';
    }

    public function maskedKey(): string
    {
        $key = $this->apiKey();

        return $key === '' ? '' : 're_…' . substr($key, -4);
    }

    public function fromAddress(): string
    {
        return trim((string) $this->configModel->get(self::FROM_ADDRESS, ''));
    }

    public function fromName(): string
    {
        return trim((string) $this->configModel->get(self::FROM_NAME, ''));
    }

    public function apiUrl(): string
    {
        return rtrim(getenv('RESEND_API_URL') ?: self::DEFAULT_URL, '/');
    }

    /**
     * Whether mail is set up to leave through Resend, from local state only. Never holds the key,
     * any part of it, or the custom API URL.
     *
     * @return array{ready:bool, problems:list<string>, active_transport:string, api_key:string, from_address:string, from_address_source:string, from_name:string, custom_api_url:bool, transport_locked:bool}
     */
    public function status(): array
    {
        $transport = (string) $this->helper->mail->getMailTransport();
        $own = $this->fromAddress();
        $from = $this->senderAddress();
        $customUrl = $this->apiUrl() !== self::DEFAULT_URL;
        $problems = array_keys(array_filter([
            'no_api_key' => $this->keySource() === 'none',
            'not_active_transport' => $transport !== 'resend',
            'invalid_from_address' => filter_var($from, FILTER_VALIDATE_EMAIL) === false,
            'custom_api_url' => $customUrl,
        ]));

        return [
            'ready' => $problems === [],
            'problems' => $problems,
            'active_transport' => mb_substr($transport, 0, 100),
            'api_key' => $this->keySource(),
            'from_address' => mb_substr($from, 0, 320),
            'from_address_source' => $own !== '' ? 'resend' : 'kanboard',
            'from_name' => mb_substr($this->fromName(), 0, 200),
            'custom_api_url' => $customUrl,
            'transport_locked' => ! MAIL_CONFIGURATION,
        ];
    }

    /** The address emails leave from: Resend's own setting, else the one in Email settings. */
    public function senderAddress(): string
    {
        return $this->fromAddress() ?: (string) $this->helper->mail->getMailSenderAddress();
    }

    public function save(?string $newKey, bool $removeKey, string $fromAddress, string $fromName): bool
    {
        $values = [
            self::FROM_ADDRESS => trim($fromAddress),
            self::FROM_NAME    => trim($fromName),
        ];

        $newKey = trim((string) $newKey);
        if ($newKey !== '') {
            $values[self::KEY] = $newKey;
        } elseif ($removeKey) {
            $values[self::KEY] = '';
        }

        $saved = $this->configModel->save($values);
        $this->memoryCache->flush();

        return $saved;
    }

    private function storedKey(): string
    {
        return trim((string) $this->configModel->get(self::KEY, ''));
    }
}
