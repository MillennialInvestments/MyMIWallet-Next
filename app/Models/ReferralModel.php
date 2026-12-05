<?php

namespace App\Models;

use CodeIgniter\Model;

#[\AllowDynamicProperties]
class ReferralModel extends Model
{
    protected $table = 'bf_users_referral_program';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = false;
    protected $allowedFields = ['user_id', 'referrer_code', 'active', 'signup_date', 'user_type', 'first_name', 'last_name', 'email', 'phone', 'address', 'city', 'state', 'country', 'zipcode', 'paypal', 'other_payment', 'user_ip_address', 'total_spend', 'days_active'];
    protected $beforeInsert = [];
    protected $beforeUpdate = [];
    protected $validationRules = [
        'name' => 'required|alpha_space|max_length[255]',
        'email' => 'required|valid_email|max_length[255]',
        'phone' => 'required|max_length[30]',
        'message' => 'permit_empty|alpha_dash|max_length[255]',
    ];
    protected $validationMessages = [];
    protected $skipValidation = false;

    protected $createdField = 'created_on';
    protected $updatedField = 'modified_on';
    protected $deletedField = '';
    protected ?bool $hasDeletedAtColumn = null;

    public function apply($data)
    {
        return $this->insert($data);
    }

    public function updateReferral($id, $data)
    {
        return $this->update($id, $data);
    }

    public function updateUser($userId, $signupDate, $referrerCode, $firstName, $lastName)
    {
        $data = [
            'ref_signup_date' => $signupDate,
            'referrer'        => 'Yes',
            'referrer_code'   => $referrerCode,
            'first_name'      => $firstName,
            'last_name'       => $lastName,
        ];

        return $this->update($userId, $data);
    }

    public function affiliateAccountSetup($userId, $referrerCode, $basicCode, $premiumCode, $goldCode)
    {
        $data = [
            'links_created' => 1,
            'basic_code'    => $basicCode,
            'premium_code'  => $premiumCode,
            'gold_code'     => $goldCode,
        ];

        return $this->set($data)
                    ->where('user_id', $userId)
                    ->update();
    }

    public function activateAffiliate($id)
    {
        $data = ['active' => 1];

        return $this->set($data)
                    ->where('id', $id)
                    ->update();
    }
        
    public function getAllReferrals()
    {
        if (! $this->db->tableExists('bf_users_referrals')) {
            return [];
        }

        $builder = $this->db->table('bf_users_referrals')
            ->select('id, signup_date, referral_email, referrer_code, type, first_name, last_name, active, total_spend');

        $this->applyDeletedAtFilter($builder, 'bf_users_referrals');

        return $builder->orderBy('signup_date', 'DESC')->limit(500)->get()->getResultArray();
    }

    public function getTotalReferrals($cuID, $cuReferrerCode)
    {
        if (empty($cuReferrerCode) || ! $this->db->tableExists('bf_users_referrals')) {
            return [];
        }

        // Select the fields you want to retrieve (e.g., signup_date, referrer_email, etc.)
        $builder = $this->db->table('bf_users_referrals')
            ->select('id, signup_date, referral_email, referrer_code, referrer_code as referral_code, type, first_name, last_name, active, total_spend')
            ->where('referrer_code', $cuReferrerCode);

        $this->applyDeletedAtFilter($builder, 'bf_users_referrals');

        return $builder->orderBy('signup_date', 'DESC')->limit(500)->get()->getResultArray();
    }
    

    public function getTotalActiveReferrals($cuID, $cuReferrerCode)
    {
        log_message('debug', 'ReferralModel L88 - $cuReferrerCode: ' . $cuReferrerCode); 
        if (empty($cuReferrerCode) || ! $this->db->tableExists('bf_users_referrals')) {
            return [];
        }

        $builder = $this->db->table('bf_users_referrals')
            // Select the grouped expression (MySQL ONLY_FULL_GROUP_BY rejected
            // the bare signup_date and 500'd Referrals pages).
            ->select('COUNT(*) as count, DATE(signup_date) as signup_date')
            ->where(['referrer_code' => $cuReferrerCode, 'active' => 1]);

        $this->applyDeletedAtFilter($builder, 'bf_users_referrals');

        return $builder->groupBy('DATE(signup_date)')->limit(500)->get()->getResultArray();
    }

    public function getMonthlyReferralStats($cuReferrerCode)
    {
        if (empty($cuReferrerCode) || ! $this->db->tableExists('bf_users_referrals')) {
            return [];
        }

        $isSqlite = ($this->db->DBDriver ?? '') === 'SQLite3';
        $yearExpr = $isSqlite ? "strftime('%Y', signup_date)" : 'YEAR(signup_date)';
        $monthExpr = $isSqlite ? "cast(strftime('%m', signup_date) as integer)" : 'MONTH(signup_date)';

        $builder = $this->db->table('bf_users_referrals')
            ->select(
                "{$yearExpr} as year, " .
                "{$monthExpr} as month, " .
                'COUNT(*) as total, ' .
                'SUM(CASE WHEN active = 1 THEN 1 ELSE 0 END) as active, ' .
                'SUM(CASE WHEN COALESCE(total_spend, 0) > 0 THEN 1 ELSE 0 END) as paying'
            )
            ->where('referrer_code', $cuReferrerCode);

        $this->applyDeletedAtFilter($builder, 'bf_users_referrals');

        return $builder->groupBy("{$yearExpr}, {$monthExpr}")
            ->orderBy('year', 'ASC')
            ->orderBy('month', 'ASC')
            ->limit(100)->get()->getResultArray();
    }

    private function applyDeletedAtFilter(\CodeIgniter\Database\BaseBuilder $builder, string $table): void
    {
        if ($this->hasDeletedAtColumn($table)) {
            $builder->where('deleted_at', null);
        }
    }

    private function hasDeletedAtColumn(string $table): bool
    {
        if ($this->hasDeletedAtColumn !== null) {
            return $this->hasDeletedAtColumn;
        }

        try {
            $this->hasDeletedAtColumn = $this->db->fieldExists('deleted_at', $table);
        } catch (\Throwable $e) {
            $this->hasDeletedAtColumn = false;
            log_message('debug', 'ReferralModel::hasDeletedAtColumn fallback: {msg}', ['msg' => $e->getMessage()]);
        }

        return $this->hasDeletedAtColumn;
    }

    public function bulkUpdateStatus(array $ids, int $userId, bool $makeActive = true)
    {
        if (empty($ids) || $userId <= 0) {
            return 0;
        }

        $builder = $this->db->table('bf_users_referrals');
        $builder->where('user_id', $userId)
                ->whereIn('id', $ids)
                ->set('active', $makeActive ? 1 : 0)
                ->set('modified_on', date('Y-m-d H:i:s'));

        $builder->update();

        return $this->db->affectedRows();
    }

    public function bulkDeleteByUser(array $ids, int $userId)
    {
        if (empty($ids) || $userId <= 0) {
            return 0;
        }

        $builder = $this->db->table('bf_users_referrals');
        $builder->where('user_id', $userId)
                ->whereIn('id', $ids)
                ->set('deleted_on', date('Y-m-d H:i:s'))
                ->set('active', 0)
                ->set('modified_on', date('Y-m-d H:i:s'));

        $builder->update();

        return $this->db->affectedRows();
    }

    public function calculateCommission($cuID, $cuReferrerCode)
    {
        if (empty($cuReferrerCode) || ! $this->db->tableExists('users')) {
            return ['total_spending' => 0];
        }

        // Step 1: Get all users referred by the current user using their referrer_code
        $referredUsers = $this->db->table('users')
            ->select('id')
            ->where('referrer_code', $cuReferrerCode)
            ->limit(500)->get()->getResultArray();
    
        if (empty($referredUsers)) {
            // No referred users, return 0 as total spending
            return ['total_spending' => 0];
        }
    
        // Extract the list of user IDs referred by the current user
        $referredUserIds = array_column($referredUsers, 'id');

        if (! $this->db->tableExists('bf_users_wallet_transactions')) {
            return ['total_spending' => 0];
        }
    
        // Step 2: Sum up transactions for all referred users in the current month and year
        $startDate = date('Y-m-01 00:00:00');
        $endDate = date('Y-m-t 23:59:59');
    
        $query = $this->db->table('bf_users_wallet_transactions')
            ->select('COALESCE(SUM(amount), 0) as total_spending')
            ->whereIn('user_id', $referredUserIds)
            ->where('submitted_date >=', $startDate)
            ->where('submitted_date <=', $endDate)
            ->limit(1)->get();
    
        $row = $query->getRowArray();
        return ['total_spending' => (float) ($row['total_spending'] ?? 0)];
    }   

    /**
     * Get affiliate details for a user, including the referrer code.
     *
     * @param int $userID
     * @return array|null
     */
    public function getAffiliateDetails($userID)
    {
        if (! $this->db->tableExists('users')) {
            return null;
        }

        return $this->db->table('users')
            ->select('id, referrer_code, email')
            ->where('id', (int) $userID)
            ->limit(1)->get()->getRowArray();
    }

    // Example: get commission history for a specific user
    public function getUserCommissionHistory($userId)
    {
        if (! $this->db->tableExists('bf_users_wallet_transactions')) {
            return [];
        }

        return $this->db->table('bf_users_wallet_transactions')
            ->select('id, transaction_id, amount, unix_timestamp')
            ->where('user_id', (int) $userId)
            ->orderBy('unix_timestamp', 'DESC')
            ->limit(100)->get()->getResultArray();
    }

    public function getEarningsBreakdown($cuID): array
    {
        $userId = (int) $cuID;
        $stats = [
            'total_earned' => 0.00,
            'pending_payout' => 0.00,
            'paid_out' => 0.00,
            'transactions' => [],
        ];

        if ($userId <= 0 || ! $this->db->tableExists('bf_users_wallet_transactions')) {
            return $stats;
        }

        $rows = $this->db->table('bf_users_wallet_transactions')
            ->select('id, transaction_id, amount, unix_timestamp, details')
            ->where('user_id', $userId)
            ->where('type', 'commission')
            ->orderBy('unix_timestamp', 'DESC')
            ->limit(100)->get()->getResultArray();

        $total = 0.0;
        foreach ($rows as $row) {
            $total += (float) ($row['amount'] ?? 0);
        }

        $stats['total_earned'] = $total;
        $stats['transactions'] = $rows;
        return $stats;
    }

    public function savePayout(array $data): bool|int|string
    {
        $table = 'bf_users_referral_payouts';
        if (! $this->db->tableExists($table)) {
            log_message('info', 'savePayout skipped: table bf_users_referral_payouts does not exist');
            return true;
        }

        return $this->db->table($table)->insert($data);
    }

    public function updatePayoutStatus(int $userId, array $data): bool
    {
        $table = 'bf_users_referral_payouts';
        if (! $this->db->tableExists($table)) {
            return true;
        }

        return (bool) $this->db->table($table)
            ->where('user_id', $userId)
            ->where('status', 'Pending')
            ->update($data);
    }

    public function storeReferral($data) {
        return $this->db->table('bf_users_referrals')
                        ->insert($data);
             
    }

    public function storeSubscriber($data) {
        return $this->db->table('bf_users_subscribers')
                        ->insert($data);     
    }

    public function saveToDatabase($data)
    {
        return $this->insert($data);
    }

    public function getReferrerCode($cuID)
    {
        // Log the current user ID
        log_message('debug', 'ReferralModel L172 - $cuID: ' . $cuID);
    
        // Retrieve user data
        $user = $this->db->table('users')
                         ->where('id', $cuID)
                         ->get()
                         ->getRowArray();
    
        // Check if user was found
        if (!$user) {
            log_message('error', 'No user found for ID ' . $cuID);
            return null;
        }
    
        // Log the current referrer code
        log_message('debug', 'ReferralModel L175 - $user[referrer_code]: ' . ($user['referrer_code'] ?? 'NULL'));
    
        // Check if referrer_code is empty or null, and assign a new one if necessary
        if (empty($user['referrer_code'])) {
            $newCode = 'MyMI-' . $cuID;
            $newCodeData = [
                'referrer_code' => $newCode,
            ];
    
            // Update user with the new referrer code
            $updateSuccess = $this->db->table('users')
                                      ->where('id', $cuID)  // Make sure to specify the 'where' clause correctly
                                      ->update($newCodeData);
    
            if ($updateSuccess) {
                log_message('info', 'New Referrer Code assigned to UserID ' . $cuID . ': ' . $newCode);
            } else {
                log_message('error', 'There was an error assigning Code: ' . $newCode . ' to UserID ' . $cuID);
                return null; // Return null or handle the error case appropriately
            }
    
            // Return the new referral code after assignment
            return $newCode;
        }
    
        // Return the existing referrer code if it's not empty
        return $user['referrer_code'];
    }    

    public function getUserReferralPerformance($cuID, $referrerCode)
    {
        // Example query: Adjust as necessary based on your DB structure
        return $this->db->table('bf_users_referrals')
                        ->select('COUNT(*) as total_referrals, SUM(total_spend) as total_spending')
                        ->where('referrer_code', $referrerCode)
                        ->get()
                        ->getRowArray();
    }
    
}
