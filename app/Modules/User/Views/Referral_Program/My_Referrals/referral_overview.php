<?php
// One row per referred user (ReferralModel::getTotalReferrals). The old table read
// city/state/country columns that bf_users_referrals does not have.
$referrals = is_array($getTotalReferrals ?? null) ? $getTotalReferrals : [];
?>
<table class="table" id="myReferralsDatatable">
    <thead>
        <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Email</th>
            <th>Signed Up</th>
            <th>Status</th>
        </tr>
    </thead>
    <tbody>
        <?php if ($referrals === []): ?>
            <tr><td colspan="5" class="text-center text-soft">No referrals yet. Share your link to get started.</td></tr>
        <?php endif; ?>
        <?php foreach ($referrals as $referral): ?>
            <?php $referral = (array) $referral; ?>
            <tr>
                <td><?= esc((string) ($referral['id'] ?? '')) ?></td>
                <td><?= esc(trim(($referral['first_name'] ?? '') . ' ' . ($referral['last_name'] ?? ''))) ?></td>
                <td><?= esc((string) ($referral['referral_email'] ?? '')) ?></td>
                <td><?= esc((string) ($referral['signup_date'] ?? '')) ?></td>
                <td><?= ! empty($referral['active']) ? 'Active' : 'Pending' ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
