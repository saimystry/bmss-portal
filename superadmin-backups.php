<?php require_once __DIR__ . '/app/page-guard.php'; ?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Benchmark School System, Westridge Campus | Daily Backups</title>
<link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge"><link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>:root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}body{background:#f6f5fa;color:#28223a}.main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}@media(max-width:767px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}dialog::backdrop{background:rgba(0,0,0,.5)}button:disabled{opacity:.5;cursor:wait}</style>
</head><body class="antialiased" data-portal-role="admin">
<div id="sidebar-component"></div><div class="main-wrapper">
<header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Super Admin workspace</p><p class="font-semibold">Daily Backups</p></div><span class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">12 midnight · Pakistan time</span></header>
<main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
<h1 class="font-heading text-3xl font-bold">Daily Backups</h1>
<p class="mt-2 max-w-4xl text-sm text-bmjs-muted">Keep the latest three successful daily database snapshots. Restore school records from any retained copy.</p>
<div id="backup-error" class="hidden mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
<div id="backup-notice" class="hidden mt-5 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900" role="status" aria-live="polite"></div>
<section class="mt-5 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
<h2 class="font-heading text-lg font-bold">Midnight schedule</h2>
<p id="backup-schedule" class="mt-2 text-sm">Checking automatic backup schedule...</p>
<p id="backup-job" class="mt-2 text-sm text-bmjs-muted"></p>
<p class="mt-3 text-xs leading-relaxed text-bmjs-muted">Keep the server powered on over weekends. If it is off at midnight, a catch-up snapshot is taken after startup; missed days cannot be recreated. Backups include accounts, students, marks, approvals, attendance, exceptions, settings and database report templates. Application files and external files need a separate server backup.</p>
</section>
<section class="mt-5 overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
<div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 p-5"><div><h2 class="font-heading text-lg font-bold">Retained backups</h2><p id="backup-count" class="mt-1 text-xs text-bmjs-muted"></p></div><div class="flex flex-wrap gap-2"><button id="refresh-backups" type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold">Refresh</button><button id="create-backup" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-semibold text-white">Create today's backup</button></div></div>
<p class="px-5 pt-4 text-xs text-bmjs-muted">Creating today's backup preserves an existing copy for today. Daily copies are replaced only as newer days arrive. A separate safety copy is kept before each restore.</p>
<div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="text-xs uppercase text-bmjs-muted"><tr><th class="px-5 py-4">Backup</th><th class="px-5 py-4">Captured (Pakistan time)</th><th class="px-5 py-4">Records</th><th class="px-5 py-4">Size</th><th class="px-5 py-4">Integrity</th><th class="px-5 py-4">Action</th></tr></thead><tbody id="backup-rows" class="divide-y divide-gray-100"></tbody></table></div>
<p id="backup-empty" class="hidden p-5 text-sm text-bmjs-muted">No daily backups yet. Create the first copy now; the three daily slots fill over the next three days.</p>
</section>
<p class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-relaxed text-amber-900">Restoring replaces the entire database with the selected snapshot. Changes saved after its capture will be removed. Everyone must sign in again using accounts and passwords that existed in the restored copy. The portal briefly pauses requests during restoration. Unsaved entries in browsers are not part of a backup.</p>
</main><div id="footer-component"></div></div>
<dialog id="restore-dialog" class="w-full max-w-xl rounded-2xl p-0 shadow-2xl" aria-labelledby="restore-heading">
<form id="restore-form" class="p-6">
<h2 id="restore-heading" class="font-heading text-xl font-bold">Restore database backup</h2><p id="restore-description" class="mt-3 text-sm leading-relaxed"></p>
<p class="mt-3 text-sm text-red-800">This replaces current school data. A safety copy is saved first. All sessions will end after the restore.</p>
<label class="mt-4 block text-sm font-semibold">Your current password<input id="restore-password" type="password" autocomplete="current-password" required maxlength="4096" class="mt-2 w-full rounded-xl border border-gray-200 px-3 py-2"></label>
<label class="mt-4 block text-sm font-semibold">Type RESTORE to confirm<input id="restore-confirmation" autocomplete="off" required pattern="RESTORE" class="mt-2 w-full rounded-xl border border-gray-200 px-3 py-2"></label>
<p id="restore-error" class="hidden mt-3 text-sm text-red-800" role="alert"></p>
<div class="mt-5 flex justify-end gap-3"><button id="cancel-restore" type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold">Cancel</button><button id="confirm-restore" type="submit" class="rounded-xl bg-bmjs-maroon px-4 py-2 text-sm font-semibold text-white">Restore selected backup</button></div>
</form></dialog>
<script src="components/components-loader.js?v=<?= filemtime(__DIR__ . '/components/components-loader.js') ?>"></script>
<script src="components/superadmin-backups.js?v=<?= filemtime(__DIR__ . '/components/superadmin-backups.js') ?>"></script>
</body></html>
