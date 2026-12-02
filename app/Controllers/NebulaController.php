<?php

namespace App\Controllers;

use App\Libraries\NebulaService;
use App\Models\AuditLogModel;

class NebulaController extends BaseController
{
    /**
     * Guarda los ajustes globales de Nebula.
     */
    public function update()
    {
        $host = trim((string) $this->request->getPost('nebula_lighthouse_host'));
        $host = preg_replace('#^https?://#i', '', $host);
        $host = rtrim($host, '/');

        $port         = (int) ($this->request->getPost('nebula_lighthouse_port') ?: NebulaService::DEFAULT_PORT);
        $relayEnabled = $this->request->getPost('nebula_relay_enabled') ? 1 : 0;
        $cipher       = (string) ($this->request->getPost('nebula_cipher') ?: 'aes');

        $rules = [
            'nebula_lighthouse_host' => 'permit_empty|string|max_length[255]',
            'nebula_lighthouse_port' => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[65535]',
            'nebula_cipher'          => 'required|in_list[aes,chacha20]',
            'nebula_ssh_port'        => 'permit_empty|integer|greater_than_equal_to[1]|less_than_equal_to[65535]',
            'nebula_ssh_auth_type'   => 'permit_empty|in_list[password,key]',
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $settings = service('settings');
        $settings->set('Nebula.lighthouseHost', $host);
        $settings->set('Nebula.lighthousePort', $port);
        $settings->set('Nebula.relayEnabled', $relayEnabled);
        $settings->set('Nebula.cipher', $cipher);
        $settings->set('Nebula.restrictedCidrs', trim((string) $this->request->getPost('nebula_restricted_cidrs')));

        $sshHost = trim((string) $this->request->getPost('nebula_ssh_host'));
        $sshUser = trim((string) $this->request->getPost('nebula_ssh_user'));
        $sshPort = (int) ($this->request->getPost('nebula_ssh_port') ?: 22);
        $authType = (string) ($this->request->getPost('nebula_ssh_auth_type') ?: 'password');

        $settings->set('Nebula.sshHost', $sshHost);
        $settings->set('Nebula.sshUser', $sshUser);
        $settings->set('Nebula.sshPort', $sshPort);
        $settings->set('Nebula.sshAuthType', $authType);

        $sshPass = (string) $this->request->getPost('nebula_ssh_password');
        if ($sshPass !== '' && $sshPass !== '********') {
            $enc = base64_encode(\Config\Services::encrypter()->encrypt($sshPass));
            $settings->set('Nebula.sshPassword', $enc);
        }

        $sshKey = trim((string) $this->request->getPost('nebula_ssh_private_key'));
        if ($sshKey !== '' && $sshKey !== '********') {
            $enc = base64_encode(\Config\Services::encrypter()->encrypt($sshKey));
            $settings->set('Nebula.sshPrivateKey', $enc);
        }

        AuditLogModel::log('SETTINGS_NEBULA_UPDATE', "Actualizó ajustes globales de Nebula (Lighthouse: {$host}:{$port}, Relay: {$relayEnabled}, Cipher: {$cipher})");

        NebulaService::syncLighthouse();

        return redirect()->to('/settings?tab=nebula')->with('success', 'Ajustes de Nebula guardados correctamente.');
    }

    /**
     * Comprueba la disponibilidad de `nebula-cert` (local o vía SSH) en formato JSON.
     */
    public function test()
    {
        $status = NebulaService::testAvailability();

        return $this->response->setJSON([
            'success' => $status['local'] || $status['remote'],
            'message' => $status['message'],
            'status'  => $status,
        ]);
    }
}
