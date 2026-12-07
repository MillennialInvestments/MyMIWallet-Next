<?php
// app/Views/themes/public/layouts/header_min.php
$uri          = $uri          ?? service('uri');
$request      = $request      ?? service('request');
$meta         = $meta         ?? [];
$siteSettings = $siteSettings ?? [];
$pageTitle    = $pageTitle    ?? ($meta['title'] ?? 'MyMI Wallet');

// CSP nonces from BaseController
$csp      = $csp ?? ['style' => '', 'script' => ''];
$cspNonce = $cspNonce ?? $csp['script'] ?? '';
?>
<!doctype html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- The shared footer assumes jQuery is loaded by every public header. -->
    <script src="<?= '/assets/vendor/jquery/jquery-3.6.0.min.js'; ?>"<?= script_nonce_attr() ?>></script>

    <title><?= esc($pageTitle) ?></title>
    <link rel="shortcut icon" href="<?= base_url('favicon.ico'); ?>" type="image/x-icon">

    <!-- Local, self-hosted CSS only -->
    <link rel="stylesheet" href="<?= base_url('assets/vendor/bootstrap5/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/vendor/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/dashlite.css'); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/dashlite3.css?ver=3.0.2'); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/bootstrap-select.min.css'); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/responsive-overrides.css'); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/inline-fixes.css') . '?v=' . (is_file(FCPATH.'assets/css/inline-fixes.css') ? filemtime(FCPATH.'assets/css/inline-fixes.css') : '1'); ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/mymiwallet.mobile.css') . '?v=' . (is_file(FCPATH.'assets/css/mymiwallet.mobile.css') ? filemtime(FCPATH.'assets/css/mymiwallet.mobile.css') : '1'); ?>">

    <?php // No inline <style nonce="<?= esc($csp['style']) >"> here. Move any previous inline CSS into responsive-overrides.css ?>
    <?php // echo service('assets')->css(); ?>
    <script nonce="<?= esc($cspNonce) ?>">
    window.__CSP_NONCE__ = <?= json_encode($cspNonce) ?>;

    (function () {
        var originalAppendChild = Document.prototype.appendChild;
        Document.prototype.appendChild = function (node) {
        try {
            if (node && node.tagName === 'SCRIPT' && window.__CSP_NONCE__ && !node.nonce) {
            node.setAttribute('nonce', window.__CSP_NONCE__);
            }
        } catch (e) {}
        return originalAppendChild.call(this, node);
        };
        var headAppendChild = HTMLHeadElement.prototype.appendChild;
        HTMLHeadElement.prototype.appendChild = function (node) {
        try {
            if (node && node.tagName === 'SCRIPT' && window.__CSP_NONCE__ && !node.nonce) {
            node.setAttribute('nonce', window.__CSP_NONCE__);
            }
        } catch (e) {}
        return headAppendChild.call(this, node);
        };
    })();
    </script>

</head>
