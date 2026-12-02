<?php

namespace Tests\Unit;

use App\Libraries\Nebula\FakeHostExecutor;
use App\Libraries\NebulaService;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class NebulaServiceTest extends CIUnitTestCase
{
    private FakeHostExecutor $fakeExecutor;

    protected function setUp(): void
    {
        parent::setUp();
        $db        = Database::connect('tests');
        $tSettings = $db->prefixTable('settings');
        $db->query("CREATE TABLE IF NOT EXISTS {$tSettings} (id INTEGER PRIMARY KEY AUTOINCREMENT, class TEXT, key TEXT, value TEXT, type TEXT, context TEXT, created_at TEXT, updated_at TEXT)");
        $db->query("DELETE FROM {$tSettings}");
        Services::resetSingle('settings');

        $this->fakeExecutor = new FakeHostExecutor();
        NebulaService::setExecutor($this->fakeExecutor);
    }

    protected function tearDown(): void
    {
        NebulaService::resetState();
        parent::tearDown();
    }

    public function testCreateCaAndSignCertThroughHostExecutorSeam(): void
    {
        $ca   = NebulaService::createCa('Test-CA');
        $cert = NebulaService::signDeviceCert(
            $ca['crt'],
            $ca['key'],
            'laptop-01',
            '10.42.0.5/8',
            'net_7',
            date('Y-m-d H:i:s', time() + 86400)
        );

        $this->assertStringContainsString('BEGIN NEBULA CERTIFICATE', $ca['crt']);
        $this->assertStringContainsString('BEGIN NEBULA CERTIFICATE', $cert['crt']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $cert['fingerprint']);
        $this->assertSame($cert['fingerprint'], NebulaService::extractFingerprintFromCert($cert['crt']));

        $details = NebulaService::inspectCert($cert['crt']);
        $this->assertIsArray($details);
        $this->assertSame(['10.42.0.5/8'], $details['details']['ips']);
        $this->assertSame(['net_7'], $details['details']['groups']);
    }

    public function testParseLighthouseTelemetryHandlesHandshakesClosesAndRestarts(): void
    {
        $now = 1764700000;
        $t1  = gmdate('c', $now - 600);
        $t2  = gmdate('c', $now - 300);
        $t3  = gmdate('c', $now - 120);
        $t4  = gmdate('c', $now - 60);

        $fpA = str_repeat('a', 64);
        $fpB = str_repeat('b', 64);
        $fpC = str_repeat('c', 64);

        $this->fakeExecutor->logs = implode("\n", [
            // Peer A handshaked before restart -> must be disconnected
            "time=\"{$t1}\" level=info msg=\"Handshake message received\" vpnIp=10.10.0.2 fingerprint={$fpA} udpAddr=\"198.51.100.1:4242\"",
            // Lighthouse restart
            "time=\"{$t2}\" level=info msg=\"Nebula interface is active\"",
            // Peer B handshaked after restart, then closed tunnel -> must be disconnected
            "time=\"{$t3}\" level=info msg=\"Handshake message received\" vpnIp=10.10.0.3 fingerprint={$fpB} udpAddr=\"198.51.100.2:50000\"",
            "time=\"{$t4}\" level=info msg=\"Close tunnel\" vpnIp=10.10.0.3 fingerprint={$fpB}",
            // Peer C handshaked after restart with no close -> must be connected
            "time=\"{$t4}\" level=info msg=\"Handshake message received\" vpnIp=10.10.0.4 fingerprint={$fpC} udpAddr=\"203.0.113.9:51820\"",
        ]);

        $telemetry = NebulaService::parseLighthouseTelemetryLogs($this->fakeExecutor->logs, $now);

        $this->assertFalse($telemetry['by_ip']['10.10.0.2']['connected']);
        $this->assertFalse($telemetry['by_ip']['10.10.0.3']['connected']);
        $this->assertTrue($telemetry['by_ip']['10.10.0.4']['connected']);
        $this->assertSame('203.0.113.9', $telemetry['by_ip']['10.10.0.4']['public_ip']);
        $this->assertSame('51820', $telemetry['by_ip']['10.10.0.4']['port']);
        $this->assertTrue($telemetry['by_fp'][$fpC]['connected']);
    }

    public function testProbeReachableIpsFiltersInvalidAndDelegatesToExecutor(): void
    {
        $this->fakeExecutor->reachableIps = [
            '10.10.0.2' => true,
            '10.10.0.3' => false,
        ];

        $result = NebulaService::probeReachableIps(['10.10.0.2', '10.10.0.3', 'not-an-ip', '10.10.0.2']);

        $this->assertSame(['10.10.0.2' => true], $result);
    }

    public function testSyncLocalLighthouseWritesConfigThroughExecutor(): void
    {
        $ca  = NebulaService::createCa('Legacy-Net');
        $net = (object) [
            'id'            => 99,
            'name'          => 'Legacy Net',
            'cidr'          => '10.99.0.0/24',
            'active'        => 1,
            'nebula_ca_crt' => $ca['crt'],
        ];

        $ok = NebulaService::syncLocalLighthouse($net, $ca['key']);

        $this->assertTrue($ok);
        $this->assertCount(1, $this->fakeExecutor->syncedYamls);
        $this->assertStringContainsString('am_lighthouse: true', $this->fakeExecutor->syncedYamls[0]);
        $this->assertStringContainsString('Legacy Net', $this->fakeExecutor->syncedYamls[0]);
    }
}
