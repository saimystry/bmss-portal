<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Fee Charge Settings | Benchmark School System</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?=filemtime(__DIR__.'/assets/css/planners.css')?>">
    <link rel="stylesheet" href="assets/css/school-office.css?v=<?=filemtime(__DIR__.'/assets/css/school-office.css')?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="portal-workspace" data-portal-role="admin">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <main class="planner-main">
            <header class="office-hero">
                <div><p>Super Admin</p><h1>Fee Charge Settings</h1><p>Choose optional charges for each billing period.</p></div>
            </header>
            <p id="voucher-status" class="my-3 text-sm text-bmjs-muted" role="status"></p>
            <section class="planner-panel" aria-labelledby="charge-title">
                <h2 id="charge-title" class="font-heading text-xl font-bold">Optional voucher charges</h2>
                <p class="office-note">Choose the billing months and the charges Accounts may apply. Saving replaces the selection for each month in the range. The late-fine setting applies to new monthly vouchers; previously issued vouchers keep their terms.</p>
                <form id="charge-period-form" class="planner-form">
                    <div class="office-form-grid"><label>From month<input name="from" type="month" required></label><label>Through month<input name="to" type="month" required></label></div>
                    <div class="office-form-grid">
                        <?php foreach (['ict'=>'ICT fee','lms'=>'LMS charges','arrears'=>'Arrears','adjustment'=>'Adjustment','fine'=>'Late fine'] as $key=>$label): ?>
                        <label class="flex items-center gap-2"><input type="checkbox" name="<?= $key ?>"> <?= $label ?></label>
                        <?php endforeach; ?>
                    </div>
                    <p id="charge-period-status" class="office-note" role="status"></p>
                    <button type="submit" class="planner-button">Save charge settings</button>
                </form>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>
    <script src="components/components-loader.js?v=<?=filemtime(__DIR__.'/components/components-loader.js')?>"></script>
    <script src="components/voucher-charge-periods.js?v=<?=filemtime(__DIR__.'/components/voucher-charge-periods.js')?>"></script>
</body>
</html>
