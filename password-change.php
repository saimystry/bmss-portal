<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password | Benchmark School System, Westridge Campus</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <style>body{font-family:Arial,sans-serif;background:#f6f5fa;color:#28223a}</style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>
<body class="min-h-screen px-4 py-12">
    <main class="mx-auto max-w-lg rounded-2xl border border-gray-200 bg-white p-6 shadow-xl sm:p-8">
        <h1 class="text-2xl font-bold">Change your password</h1>
        <p class="mt-2 text-sm text-gray-600">Your account needs a new password before you can continue to the school portal.</p>
        <div id="page-error" class="mt-4 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>
        <form id="password-form" class="mt-6 space-y-4">
            <label class="block text-sm font-semibold">Current password
                <input id="current-password" type="password" autocomplete="current-password" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5">
            </label>
            <label class="block text-sm font-semibold">New password
                <input id="new-password" type="password" autocomplete="new-password" minlength="4" maxlength="4096" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5">
            </label>
            <label class="block text-sm font-semibold">Confirm new password
                <input id="confirm-password" type="password" autocomplete="new-password" minlength="4" maxlength="4096" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5">
            </label>
            <button type="submit" class="w-full rounded-lg bg-bmjs-maroon px-4 py-3 font-bold text-white hover:bg-bmjs-accent">Save new password</button>
        </form>
    </main>
    <script src="components/password-change.js?v=<?= filemtime(__DIR__ . "/components/password-change.js") ?>"></script>
</body>
</html>
