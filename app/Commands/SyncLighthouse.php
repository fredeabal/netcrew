<?php

namespace App\Commands;

use App\Libraries\NebulaService;
use App\Models\NetworkModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SyncLighthouse extends BaseCommand
{
    protected $group       = 'NetCrew';
    protected $name        = 'nebula:sync-lighthouse';
    protected $description = 'Configura /etc/nebula/config.yml con la red activa y reinicia el servicio Lighthouse.';

    public function run(array $params)
    {
        if (NebulaService::syncLighthouse()) {
            $msg = NebulaService::getGlobalCa() !== null
                ? 'Lighthouse global sincronizado (10.0.0.1/8).'
                : 'Lighthouse local sincronizado.';
            CLI::write($msg, 'green');
        } else {
            CLI::error('No se pudo sincronizar el Lighthouse local.');
        }
    }
}
