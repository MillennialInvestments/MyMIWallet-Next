<div class="nk-block">
    <div class="card card-bordered">
        <div class="card-aside-wrap">            
            <div class="card-inner card-inner-lg">
                <div class="nk-block-head nk-block-head-lg">
                    <div class="nk-block-between">
                        <div class="nk-block-head-content">
                            <h4 class="nk-block-title">Security Settings</h4>
                            <div class="nk-block-des">
                                <p>These settings help you keep your account secure.</p>
                            </div>
                        </div>
                        <div class="nk-block-head-content align-self-start d-lg-none">
                            <a href="#" class="toggle btn btn-icon btn-trigger mt-n1" data-bs-target="userAside"><em class="icon ni ni-menu-alt-r"></em></a>
                        </div>
                    </div>
                </div><!-- .nk-block-head -->
                <div class="nk-block-head nk-block-head-sm">
                    <div class="nk-block-head-content">
                        <h6>Change Password</h6>
                        <p>We email you a secure link to set a new password.</p>
                    </div>
                </div><!-- .nk-block-head -->
                <div class="nk-block-content">
                    <div class="gy-3">
                        <div class="g-item">
                            <ul class="align-center flex-wrap flex-sm-nowrap gx-3 gy-2">
                                <li class="order-md-last">
                                    <!-- The old button opened #resetUserPasswordModal, which no page defines. -->
                                    <a class="btn btn-primary text-white" href="<?= esc(site_url('forgot-password'), 'attr') ?>">Change Password</a>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div><!-- .nk-block-content -->
                <div class="nk-block-head nk-block-head-sm mt-4">
                    <div class="nk-block-head-content">
                        <h6>Two-Factor Authentication</h6>
                        <p>Require a code from your authenticator app when you sign in.</p>
                    </div>
                </div><!-- .nk-block-head -->
                <div class="nk-block-content">
                    <a class="btn btn-outline-primary" href="<?= esc(site_url('Account/Two-Factor'), 'attr') ?>">Manage Two-Factor</a>
                </div><!-- .nk-block-content -->
            </div>
            <?php 
            $controlCenterData = [];
            echo view('UserModule\Views\Dashboard\Account\ControlCenter', $controlCenterData); 
            ?>
        </div><!-- .card-aside-wrap -->
    </div><!-- .card -->
</div><!-- .nk-block -->