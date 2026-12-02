<?php

namespace Tests\Unit;

use App\Libraries\ShareTokenProvisioner;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class ShareTokenProvisionerTest extends CIUnitTestCase
{
    protected $db;
    private ShareTokenProvisioner $provisioner;

    protected function setUp(): void
    {
        parent::setUp();

        $encConfig      = config('Encryption');
        $encConfig->key = 'hex2bin:' . str_repeat('b2', 32);
        Services::resetSingle('encrypter');

        $this->db = Database::connect('tests');

        $tSettings = $this->db->prefixTable('settings');
        $tNetworks = $this->db->prefixTable('networks');
        $tDevices  = $this->db->prefixTable('devices');
        $tTokens   = $this->db->prefixTable('device_share_tokens');

        $this->db->query("CREATE TABLE IF NOT EXISTS {$tSettings} (id INTEGER PRIMARY KEY AUTOINCREMENT, class TEXT, key TEXT, value TEXT, type TEXT, context TEXT, created_at TEXT, updated_at TEXT)");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$tNetworks} (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_id INTEGER, name TEXT, cidr TEXT, interface TEXT, port INTEGER, dns TEXT, active INTEGER DEFAULT 1, nebula_ca_crt TEXT, nebula_ca_key TEXT, created_at TEXT, updated_at TEXT)");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$tDevices} (id INTEGER PRIMARY KEY AUTOINCREMENT, network_id INTEGER, name TEXT, ip_address TEXT, public_key TEXT, nebula_crt TEXT, nebula_key TEXT, nebula_groups TEXT, device_type TEXT, routing_mode TEXT, active INTEGER DEFAULT 1, expires_at TEXT, last_seen TEXT, created_at TEXT, updated_at TEXT)");
        $this->db->query("CREATE TABLE IF NOT EXISTS {$tTokens} (id INTEGER PRIMARY KEY AUTOINCREMENT, device_id INTEGER, token TEXT, expires_at TEXT, used INTEGER DEFAULT 0, created_at TEXT)");

        $this->db->query("DELETE FROM {$tSettings}");
        $this->db->query("DELETE FROM {$tNetworks}");
        $this->db->query("DELETE FROM {$tDevices}");
        $this->db->query("DELETE FROM {$tTokens}");

        Services::resetSingle('settings');
        $this->provisioner = new ShareTokenProvisioner($this->db);
    }

    private function seedDevice(array $netOverrides = [], array $devOverrides = []): array
    {
        $enc = Services::encrypter();
        $this->db->table('networks')->insert(array_merge([
            'owner_id'      => 1,
            'name'          => 'CorpNet',
            'cidr'          => '10.50.0.0/24',
            'interface'     => 'nebula0',
            'port'          => 4242,
            'dns'           => '1.1.1.1',
            'active'        => 1,
            'nebula_ca_crt' => 'CA_PEM',
            'nebula_ca_key' => base64_encode($enc->encrypt('CA_KEY')),
        ], $netOverrides));
        $netId = (int) $this->db->insertID();

        $this->db->table('devices')->insert(array_merge([
            'network_id' => $netId,
            'name'       => 'MacBook',
            'ip_address' => '10.50.0.2',
            'public_key' => str_repeat('d', 64),
            'nebula_crt' => 'DEV_CRT',
            'nebula_key' => base64_encode($enc->encrypt('DEV_KEY')),
            'active'     => 1,
        ], $devOverrides));
        $devId = (int) $this->db->insertID();

        return [$netId, $devId];
    }

    public function testTokenTransitionsFromZeroToOneToTwoAndRejectsReplay(): void
    {
        [, $devId] = $this->seedDevice();

        $issued = $this->provisioner->issue($devId, 60);
        $token  = $issued['token'];
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $token);

        // View consumes 0 -> 1
        $view1 = $this->provisioner->consumeForView($token);
        $this->assertTrue($view1['ok']);
        $this->assertStringContainsString('DEV_KEY', $view1['config']);

        // Second view must fail (already used=1)
        $view2 = $this->provisioner->consumeForView($token);
        $this->assertFalse($view2['ok']);
        $this->assertSame(404, $view2['status']);

        // Download consumes 1 -> 2
        $dl1 = $this->provisioner->consumeForDownload($token, 'yml');
        $this->assertTrue($dl1['ok']);
        $this->assertSame('application/yaml; charset=utf-8', $dl1['bundle']['contentType']);
        $this->assertStringContainsString('DEV_KEY', $dl1['bundle']['body']);

        // Second download must fail (already used=2)
        $dl2 = $this->provisioner->consumeForDownload($token, 'yml');
        $this->assertFalse($dl2['ok']);
        $this->assertSame(404, $dl2['status']);
    }

    public function testIssueReplacesPreviousTokenAndRejectsInactiveDevice(): void
    {
        [, $devId] = $this->seedDevice([], ['active' => 0]);

        $first  = $this->provisioner->issue($devId);
        $second = $this->provisioner->issue($devId);

        $count = $this->db->table('device_share_tokens')->where('device_id', $devId)->countAllResults();
        $this->assertSame(1, $count);
        $this->assertNotSame($first['token'], $second['token']);

        $view = $this->provisioner->consumeForView($second['token']);
        $this->assertFalse($view['ok']);
        $this->assertSame(404, $view['status']);
    }

    public function testPreviewBotDetection(): void
    {
        $this->assertTrue($this->provisioner->isPreviewBot('WhatsApp/2.23.20.0 A'));
        $this->assertTrue($this->provisioner->isPreviewBot('Slackbot-LinkExpanding 1.0'));
        $this->assertFalse($this->provisioner->isPreviewBot('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'));
    }
}
