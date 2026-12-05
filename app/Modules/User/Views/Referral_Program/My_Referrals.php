<?php
// From ReferralService::getUserReferralData() (ReferralController::My_Referrals).
$userReferrals                          = is_array($userReferralData ?? null) ? $userReferralData : [];
$userAccount                            = is_array($userAccount ?? null) ? $userAccount : [];

$cuWalletID                             = $userReferrals['cuWalletID'] ?? ($userAccount['cuWalletID'] ?? null);
$cuReferrerCode                         = $userReferrals['cuReferrerCode'] ?? ($userAccount['cuReferrerCode'] ?? null);
$getTotalReferrals                      = $userReferrals['getTotalReferrals'] ?? [];
$totalReferrals                         = $userReferrals['totalReferrals'] ?? 0;
$getTotalActiveReferrals                = $userReferrals['getTotalActiveReferrals'] ?? [];
$totalActiveReferrals                   = $userReferrals['totalActiveReferrals'] ?? 0;
// $cuReferrerCode                         = $userAccount['cuReferrerCode'];
// $this->db->from('users'); 
// $this->db->where('referral_code', $cuReferrerCode); 
// $getReferrals                           = $this->db->get(); 

$viewData                               = array(
    'cuReferrerCode'                    => $cuReferrerCode,
    'cuWalletID'                        => $cuWalletID,
    'getTotalReferrals'                 => $getTotalReferrals,
    'totalReferrals'                    => $totalReferrals,
    'getTotalActiveReferrals'           => $getTotalActiveReferrals,
    'totalActiveReferrals'              => $totalActiveReferrals,
    'userAccount'                       => $userAccount,
)
?>
<div class="nk-block">
    <div class="row gy-gs">
        <div class="col-lg-12 col-xl-12">
            <div class="nk-block">
                <div class="nk-block-head-xs">
                    <div class="nk-block-head-content">
                        <h1 class="nk-block-title title">My Referrals</h1>
                        <a href="<?php echo site_url('/Referral-Program/Apply'); ?>">Return to Referral Program</a>							
                    </div>
                </div>
            </div>
            <div class="nk-block pt-3">
                <div class="row">
                    <div class="col-12">
                        <?= view('UserModule\Views\Referral_Program\My_Referrals\referral_overview', $viewData); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>