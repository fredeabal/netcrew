<?php

namespace Tests\Unit;

use App\Libraries\Nebula\FakeHostExecutor;
use App\Libraries\NebulaService;
use App\Libraries\PeerStatusResolver;
use App\Models\DeviceModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class PeerStatusResolverTest extends CIUnitTestCase
{
    protected $db;
    private FakeHostExecutor $fakeExecutor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = Database::connect('tests');
        $tDevices = $this->db->prefixTable('devices');
        $this->db->query("CREATE TABLE IF NOT EXISTS {$tDevices} (id INTEGER PRIMARY KEY AUTOINCREMENT, network_id INTEGER, name TEXT, ip_address TEXT, public_key TEXT, nebula_crt TEXT, nebula_key TEXT, nebula_groups TEXT, device_type TEXT, routing_mode TEXT, active INTEGER DEFAULT 1, expires_at TEXT, last_seen TEXT, created_at TEXT, updated_at TEXT)");
        $this->db->query("DELETE FROM {$tDevices}");

        $this->fakeExecutor = new FakeHostExecutor();
        NebulaService::setExecutor($this->fakeExecutor);
    }

    protected function tearDown(): void
    {
        NebulaService::resetState();
        parent::tearDown();
    }

    public function testResolveForNetworkMergesTelemetryAndIcmpProbeAndThrottlesLastSeen(): void
    {
        $fp1 = str_repeat('1', 64);
        $fp2 = str_repeat('2', 64);

        $this->db->table('devices')->insert([
            'network_id' => 1,
            'name'       => 'Node1',
            'ip_address' => '10.60.0.2',
            'public_key' => $fp1,
            'active'     => 1,
            'last_seen'  => null,
        ]);
        $id1 = (int) $this->db->insertID();

        $recentSeen = date('Y-m-d H:i:s', time() - 60);
        $this->db->table('devices')->insert([
            'network_id' => 1,
            'name'       => 'Node2',
            'ip_address' => '10.60.0.3',
            'public_key' => $fp2,
            'active'     => 1,
            'last_seen'  => $recentSeen,
        ]);
        $id2 = (int) $this->db->insertID();

        $nowIso = gmdate('c', time() - 30);
        $this->fakeExecutor->logs = implode("\n", [
            "time=\"{$nowIso}\" level=info msg=\"Handshake message received\" vpnIp=10.60.0.2 fingerprint={$fp1} udpAddr=\"198.51.100.10:4242\"",
            "time=\"{$nowIso}\" level=info msg=\"Handshake message received\" vpnIp=10.60.0.3 fingerprint={$fp2} udpAddr=\"198.51.100.11:4242\"",
        ]);
        // Only Node1 responds to ICMP probe
        $this->fakeExecutor->reachableIps = ['10.60.0.2' => true];

        $model    = new DeviceModel($this->db);
        $resolver = new PeerStatusResolver($model);
        $devices  = $model->where('network_id', 1)->findAll();

        $peers = $resolver->resolveForNetwork($devices);

        $this->assertTrue($peers[$fp1]['connected']);
        $this->assertSame('198.51.100.10:4242', $peers[$fp1]['endpoint']);
        $this->assertFalse($peers[$fp2]['connected']);

        // Node1 last_seen was null -> persisted; Node2 was updated 60s ago (< 300s) -> throttled
        $row1 = $model->find($id1);
        $row2 = $model->find($id2);
        $this->assertNotNull($row1->last_seen);
        $this->assertSame($recentSeen, $row2->last_seen);
    }
}
