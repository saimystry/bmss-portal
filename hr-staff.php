<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff Profiles | Benchmark School System, Westridge Campus</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?= filemtime(__DIR__ . '/assets/css/planners.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap">
    <style>
        #staff-dialog[open] { position: fixed; inset: 0; margin: auto; width: min(44rem, calc(100% - 2rem)); max-height: calc(100dvh - 2rem); overflow: auto; background: white; }
        #staff-dialog::backdrop { background: #211831bb; }
        #staff-photo-preview { width: 5rem; height: 5rem; object-fit: cover; border-radius: .75rem; }
    </style>
    <link rel="stylesheet" href="assets/css/office-workspace.css?v=<?=filemtime(__DIR__.'/assets/css/office-workspace.css')?>">
</head>
<body class="portal-workspace office-workspace" data-portal-role="campus">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <main class="planner-main">
            <header class="planner-heading">
                <div class="planner-heading-icon"><i class="fa-solid fa-address-card" aria-hidden="true"></i></div>
                <div>
                    <p class="text-sm font-semibold text-bmjs-muted">HR workspace</p>
                    <h1 class="font-heading text-3xl font-bold">Staff Profiles</h1>
                    <p class="mt-1 text-sm text-bmjs-muted">Manage staff contact details, profile pictures, qualifications, and professional experience.</p>
                </div>
            </header>
            <?php require __DIR__.'/components/office-navigation.php'; ?>
            <section class="planner-panel" aria-labelledby="staff-directory">
                <h2 id="staff-directory" class="font-heading text-xl font-bold">Staff directory</h2>
                <label class="mt-3 block text-sm font-semibold">Search staff
                    <input id="staff-search" type="search" placeholder="Name, username, or role" class="mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2 font-normal">
                </label>
                <p id="staff-status" class="mt-3 text-sm text-bmjs-muted" role="status">Loading staff…</p>
                <div class="office-table-wrap">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50"><tr><th scope="col" class="p-3">Staff member</th><th scope="col" class="p-3">Role</th><th scope="col" class="p-3">Sign-in status</th><th scope="col" class="p-3"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody id="staff-rows" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
            </section>
        </main>
        <div id="footer-component"></div>
    </div>
    <dialog id="staff-dialog" aria-labelledby="staff-profile-title" class="rounded-2xl p-5 shadow-2xl">
        <h2 id="staff-profile-title" class="font-heading text-xl font-bold">Staff profile</h2>
        <p id="staff-employee-number" class="mt-1 text-sm text-bmjs-muted"></p>
        <form id="staff-profile-form" class="planner-form">
            <fieldset class="flex flex-wrap items-start gap-4 rounded-xl border border-gray-200 p-3">
                <legend class="px-1 text-sm font-semibold">Profile picture</legend>
                <img id="staff-photo-preview" alt="Current profile picture" hidden>
                <div>
                    <input id="staff-photo-file" name="photo" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Choose a profile picture" aria-describedby="staff-photo-help">
                    <p id="staff-photo-help" class="mt-1 text-xs text-bmjs-muted">JPEG, PNG, or WebP up to 30 MB and 24 megapixels. Photos are saved at 200 KB or less.</p>
                    <label id="staff-photo-remove" class="mt-2 text-sm" hidden><input name="remove_photo" type="checkbox" value="1"> Remove current picture</label>
                </div>
            </fieldset>
            <div class="grid gap-3 sm:grid-cols-2">
                <?php foreach ([
                    'father_or_husband_name' => ['Father or husband name', 'text', 180],
                    'cnic' => ['CNIC', 'text', 15],
                    'phone' => ['Phone', 'tel', 40],
                    'email' => ['Email', 'email', 254],
                ] as $field => [$label, $type, $length]): ?>
                    <label class="text-sm font-semibold"><?= $label ?>
                        <input name="<?= $field ?>" type="<?= $type ?>" maxlength="<?= $length ?>" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2 font-normal"<?= $field === 'cnic' ? ' placeholder="12345-1234567-1"' : '' ?>>
                    </label>
                <?php endforeach; ?>
            </div>
            <label class="block text-sm font-semibold">Qualifications
                <textarea name="qualifications" rows="3" maxlength="5000" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2 font-normal"></textarea>
            </label>
            <label class="block text-sm font-semibold">Professional history and experience
                <textarea name="professional_history" rows="4" maxlength="10000" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2 font-normal"></textarea>
            </label>
            <p id="staff-profile-error" class="text-sm text-red-800" role="alert"></p>
            <div class="flex flex-wrap justify-end gap-2">
                <button id="staff-profile-cancel" class="planner-button planner-button-secondary" type="button">Cancel</button>
                <button class="planner-button" type="submit">Save profile</button>
            </div>
        </form>
    </dialog>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . '/components/components-loader.js') ?>"></script>
    <script src="components/hr-staff.js?v=<?= filemtime(__DIR__ . '/components/hr-staff.js') ?>"></script>
</body>
</html>
