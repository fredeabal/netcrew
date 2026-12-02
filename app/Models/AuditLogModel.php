<?php

namespace App\Models;

use CodeIgniter\Model;

class AuditLogModel extends Model
{
    protected $table            = 'audit_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'object';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'company_id',
        'user_id',
        'username',
        'action',
        'description',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $useTimestamps = false;

    /**
     * Filtra registros de auditoría por empresa (opcional) y término de búsqueda.
     */
    public function scopeForAudit(?int $companyId = null, ?string $search = null): self
    {
        if ($companyId !== null) {
            $this->where('audit_logs.company_id', $companyId);
        }

        $this->orderBy('id', 'DESC');

        if ($search !== null && $search !== '') {
            $this->groupStart()
                ->like('username', $search)
                ->orLike('action', $search)
                ->orLike('description', $search)
                ->orLike('ip_address', $search)
                ->groupEnd();
        }

        return $this;
    }

    /**
     * Helper estático para registrar un log de auditoría fácilmente
     */
    public static function log(string $action, string $description = '', ?int $userId = null, ?string $username = null, ?int $companyId = null): void
    {
        try {
            $user = auth()->user();
            $request = service('request');

            $resolvedCompanyId = $companyId;
            if ($resolvedCompanyId === null && $user && ! empty($user->company_id)) {
                $resolvedCompanyId = (int) $user->company_id;
            }

            $data = [
                'company_id'  => $resolvedCompanyId,
                'user_id'     => $userId ?? ($user ? $user->id : null),
                'username'    => $username ?? ($user ? ($user->username ?? $user->email) : 'Sistema'),
                'action'      => $action,
                'description' => $description,
                'ip_address'  => $request ? $request->getIPAddress() : '127.0.0.1',
                'user_agent'  => $request ? mb_substr((string) $request->getUserAgent(), 0, 255) : null,
                'created_at'  => date('Y-m-d H:i:s'),
            ];

            (new self())->insert($data);
        } catch (\Throwable $e) {
            log_message('error', 'Fallo al registrar log de auditoría: ' . $e->getMessage());
        }
    }
}

