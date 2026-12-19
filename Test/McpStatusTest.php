<?php

require_once 'tests/units/Base.php';

use JsonRPC\Exception\AccessDeniedException;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Resend\Model\McpStatus;
use Kanboard\Plugin\Resend\Model\ResendConfig;
use Kanboard\Plugin\Resend\Plugin;
use KanboardTests\units\Base;

class McpStatusTest extends Base
{
    private const STORED = 're_Zq9Xw7Kv5Jt3Hb8Nd2';
    private const ENV = 're_Yf4Gp6Lc1Rm0Sg7Ue3';

    protected function setUp(): void
    {
        parent::setUp();
        (new Plugin($this->container))->initialize();
        $this->container['configModel']->save([
            'mail_transport' => 'resend',
            'mail_sender_address' => 'kanboard@example.org',
            ResendConfig::KEY => self::STORED,
        ]);
        $this->loginAs(Role::APP_ADMIN);
    }

    protected function tearDown(): void
    {
        putenv('RESEND_API_KEY');
        putenv('RESEND_API_URL');
        parent::tearDown();
    }

    private function loginAs(string $role): void
    {
        $id = $this->container['userModel']->create(['username' => 'u' . bin2hex(random_bytes(4)), 'role' => $role]);
        $this->container['userSession']->initialize($this->container['userModel']->getById($id));
    }

    private function seed(array $settings): void
    {
        $this->container['configModel']->save($settings);
    }

    private function check(): array
    {
        $this->container['memoryCache']->flush();
        return (new McpStatus($this->container))->checkStatus([]);
    }

    // Catches: a missing or weaker role check. Anything below app admin cannot open the settings page either.
    public function testOnlyAppAdminsMayCheck(): void
    {
        $this->assertTrue($this->check()['ready']);
        foreach ([Role::APP_MANAGER, Role::APP_USER, null] as $role) {
            $_SESSION = [];
            if ($role !== null) {
                $this->loginAs($role);
            }
            try {
                $this->check();
                $this->fail('Expected AccessDeniedException for ' . ($role ?? 'a signed-out session'));
            } catch (AccessDeniedException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testReadySetup(): void
    {
        $status = $this->check();
        $this->assertMatchesRegularExpression('#^https?://.+(resend/settings|ResendSettingsController)#', $status['settings_url']);
        unset($status['settings_url']);
        $this->assertSame([
            'ready' => true,
            'problems' => [],
            'active_transport' => 'resend',
            'api_key' => 'stored',
            'from_address' => 'kanboard@example.org',
            'from_address_source' => 'kanboard',
            'from_name' => '',
            'custom_api_url' => false,
            'transport_locked' => false,
            'note' => 'Configuration only. No request was sent to Resend.',
        ], $status);
    }

    // Catches: reporting a key that is missing, or calling an environment key stored.
    public function testKeySources(): void
    {
        $this->seed([ResendConfig::KEY => '']);
        $none = $this->check();
        $this->assertSame('none', $none['api_key']);
        $this->assertSame(['no_api_key'], $none['problems']);
        $this->assertFalse($none['ready']);

        putenv('RESEND_API_KEY=' . self::ENV);
        $env = $this->check();
        $this->assertSame('env', $env['api_key']);
        $this->assertSame([], $env['problems']);
    }

    public function testAnotherActiveTransportIsAProblem(): void
    {
        $this->seed(['mail_transport' => 'smtp']);
        $status = $this->check();
        $this->assertSame('smtp', $status['active_transport']);
        $this->assertSame(['not_active_transport'], $status['problems']);
    }

    // Catches: reporting the sender from one place and sending from another.
    public function testSenderAddress(): void
    {
        $this->seed([ResendConfig::FROM_ADDRESS => 'noreply@mail.example.org', ResendConfig::FROM_NAME => 'Projects']);
        $status = $this->check();
        $this->assertSame('noreply@mail.example.org', $status['from_address']);
        $this->assertSame('resend', $status['from_address_source']);
        $this->assertSame('Projects', $status['from_name']);

        $this->seed([ResendConfig::FROM_ADDRESS => 'not-an-email']);
        $this->assertSame(['invalid_from_address'], $this->check()['problems']);

        $this->seed([ResendConfig::FROM_ADDRESS => '', 'mail_sender_address' => 'broken']);
        $fallback = $this->check();
        $this->assertSame('broken', $fallback['from_address']);
        $this->assertSame('kanboard', $fallback['from_address_source']);
        $this->assertSame(['invalid_from_address'], $fallback['problems']);
    }

    // Catches: returning the URL, which can name an internal host.
    public function testCustomApiUrlIsReportedButNotReturned(): void
    {
        putenv('RESEND_API_URL=http://user:pw@mock.internal:9/');
        $status = $this->check();
        $this->assertTrue($status['custom_api_url']);
        $this->assertSame(['custom_api_url'], $status['problems']);
        foreach (['mock', 'internal', 'pw'] as $part) {
            $this->assertStringNotContainsString($part, json_encode($status));
        }
        putenv('RESEND_API_URL=' . ResendConfig::DEFAULT_URL . '/');
        $this->assertFalse($this->check()['custom_api_url']);
    }

    // Catches: the masked key, a prefix, or any other fragment of four or more characters in the answer.
    public function testNoPartOfAnyKeyIsReturned(): void
    {
        putenv('RESEND_API_KEY=' . self::ENV);
        foreach ([self::STORED, ''] as $stored) {
            $this->seed([ResendConfig::KEY => $stored]);
            $json = json_encode($this->check(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            foreach ([self::STORED, self::ENV] as $key) {
                $secret = substr($key, 3);
                for ($i = 0; $i <= strlen($secret) - 4; $i++) {
                    $this->assertStringNotContainsString(substr($secret, $i, 4), $json);
                }
            }
            $this->assertStringNotContainsString('re_', $json);
        }
    }

    // Catches: a probe. Read-only tokens may call this, and Resend must never hear about it.
    public function testSendsNothingAndWritesNothing(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        putenv('RESEND_API_URL=http://' . stream_socket_get_name($server, false));
        $pdo = $this->container['db']->getConnection();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        $dump = fn () => array_map(fn ($table) => $pdo->query("SELECT * FROM \"$table\"")->fetchAll(\PDO::FETCH_ASSOC), $tables);
        $before = $dump();
        $this->check();
        $this->assertSame($before, $dump());

        $read = [$server];
        $write = $except = null;
        $this->assertSame(0, stream_select($read, $write, $except, 0), 'no connection may reach the API URL');
        fclose($server);
    }

    // MAIL_CONFIGURATION is a constant, so the locked case needs a PHP process of its own.
    public function testLockedMailConfiguration(): void
    {
        $code = <<<'PHP'
            define('MAIL_CONFIGURATION', false); define('MAIL_TRANSPORT', 'resend'); define('MAIL_FROM', 'locked@example.org');
            define('DB_DRIVER', 'sqlite'); define('DB_FILENAME', ':memory:');
            require 'vendor/autoload.php'; require 'tests/units/Base.php'; require $argv[1];
            $case = new class('locked') extends KanboardTests\units\Base {
                public function report(): array { $this->setUp(); return (new Kanboard\Plugin\Resend\Model\ResendConfig($this->container))->status(); }
            };
            echo json_encode($case->report());
            PHP;
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, '--', (new \ReflectionClass(ResendConfig::class))->getFileName()],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($process);
        $status = json_decode($out, true);
        $this->assertIsArray($status, $out . $err);
        $this->assertTrue($status['transport_locked']);
        $this->assertSame('resend', $status['active_transport']);
        $this->assertSame('locked@example.org', $status['from_address']);
        $this->assertSame(['no_api_key'], $status['problems']);
    }
}
