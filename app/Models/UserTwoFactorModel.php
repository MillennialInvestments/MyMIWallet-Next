<?php
// PATCH: model for storing 2FA secrets
namespace App\Models;

use CodeIgniter\Model;

class UserTwoFactorModel extends Model
{
    protected $table      = 'bf_users_2fa';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'user_id','is_enabled','secret_ciphertext','secret_iv','secret_tag','backup_codes_hashes','created_at','updated_at'
    ];
    protected $useTimestamps = false;

    public function byUser(int $userId): ?array
    {
        // Model::first() fatals when the query fails (column drift on older
        // databases); report "no 2FA row" instead of a 500.
        $result = $this->builder()->where('user_id', $userId)->limit(1)->get();

        return $result === false ? null : $result->getRowArray();
    }
}
