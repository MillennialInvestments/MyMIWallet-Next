<?php 
// app/Views/themes/public/layouts/header.php
// Safe defaults for view-only usage
$uri         = $uri         ?? service('uri');
$request     = $request     ?? service('request');
$meta        = $meta        ?? [];
$siteSettings= $siteSettings?? [];
$pageTitle   = $pageTitle   ?? ($meta['title'] ?? 'MyMI Wallet');
helper('security');
$rawHeaderNonce = $cspNonce ?? ($csp['script'] ?? (service('renderer')->getData('cspNonce') ?? ''));
$cspNonce = is_array($rawHeaderNonce) ? ($rawHeaderNonce['script'] ?? '') : (string) $rawHeaderNonce;
$viewFileData               = [
    'siteSettings'          => $siteSettings,
    'uri'                   => $uri,
    'request'               => $request,
    'meta'                  => $meta,
    'pageTitle'             => $pageTitle,
    'nonce'                 => $nonce ?? [],
    'csp'                   => $csp ?? [],
]; 
?>
<!DOCTYPE html>
<html lang="en" data-env="<?= esc(strtolower(ENVIRONMENT), 'attr') ?>">
<head>  
    <link rel="shortcut icon" type="image/png" href="/favicon.ico">
    <!-- Load jQuery before any body view can register a ready callback. -->
    <script src="<?= '/assets/vendor/jquery/jquery-3.6.0.min.js'; ?>"<?= script_nonce_attr() ?>></script>
    <?= view('themes/public/layouts/metadata-information', $viewFileData); ?>
    <?= view('themes/public/layouts/header-information', $viewFileData); ?>
    <?= view('themes/public/layouts/css-links'); ?>
    <?php // echo service('assets')->css(); ?>
    <?php //if ($uri->getSegment(2) === 'register'): ?>
        <!-- <script src="https://www.google.com/recaptcha/api.js?render=<?php // echo config('App')->recaptchaSiteKey; ?>"></script> -->
    <?php //endif; ?>
    <link rel="shortcut icon" href="<?= base_url('favicon.ico'); ?>" type="image/x-icon">
    <style nonce="<?= esc($cspNonce) ?>">
        .grecaptcha-badge{visibility: hidden}
    </style>
    <script nonce="<?= esc($cspNonce) ?>">
        // grecaptcha.ready(function() {
        //     grecaptcha.execute('<?php //echo RECAPTCHA_SITE_KEY; ?>', {action: 'form_submission'}).then(function(token) {
        //         document.querySelector('.g-recaptcha-response').value = token;
        //     });
        // });
    </script>
    <?php if (config('Security')->csrfProtection): ?>
        <meta name="csrf-header" content="<?= esc(config('Security')->headerName ?? 'X-CSRF-TOKEN', 'attr') ?>">
        <meta name="csrf-token"  content="<?= esc(csrf_hash(), 'attr') ?>">
    <?php endif; ?>
    <script src="<?= '/assets/js/csrf-shim.js' ?>" nonce="<?= esc($cspNonce ?? '') ?>"></script>
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=G-2FS4BNS0SL"></script>
    <script nonce="<?= esc($cspNonce) ?>">
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());

        gtag('config', 'G-2FS4BNS0SL');
    </script>

    <!-- Meta Pixel Code -->
    <script nonce="<?= esc($cspNonce) ?>">
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    if (!window.__mymiMetaPixelInitialized) {
    fbq('init', '1066980131308331');
    window.__mymiMetaPixelInitialized = true;
}
    fbq('track', 'PageView');
    </script>
    <noscript><img height="1" width="1" class=" d-none"
    src="https://www.facebook.com/tr?id=1066980131308331&ev=PageView&noscript=1"
    /></noscript>
    <!-- End Meta Pixel Code -->
    <?php if (ENVIRONMENT !== 'production'): ?>
        <script src="<?= '/assets/js/dev-html-guard.js' ?>" defer></script>
        <!-- Clarity tracking code for https://mymiwallet.com/ -->
        <script type="text/javascript" nonce="<?= esc($cspNonce) ?>">
            (function(c,l,a,r,i,t,y){
                c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
                t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
                y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
            })(window, document, "clarity", "script", "u766iff868");
        </script>
    <?php endif; ?>
</head>
