<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Users</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>:root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}body{background:#f6f5fa;color:#28223a}.main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}@media(max-width:767px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}</style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
<style>
.account-workspaces{border:1px solid #e8e4ef;border-radius:14px;padding:16px;background:#faf9fd}
.account-workspaces[hidden],.account-workspace-option[hidden]{display:none}
.account-workspaces legend{padding:0 5px;font-size:.875rem;font-weight:600}
.account-workspaces p{margin:0 0 12px;color:#766d84;font-size:.8rem;line-height:1.45}
.account-workspace-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.account-workspace-option{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid #e5e0ec;border-radius:10px;background:white;font-size:.875rem;font-weight:600;cursor:pointer}
.account-workspace-option:has(input:checked){border-color:#6d4a88;background:#f3eef8;color:#553472}
.account-workspace-option input{width:16px;height:16px;margin:0;accent-color:#694484}
@media(max-width:420px){.account-workspace-options{grid-template-columns:1fr}}
</style>
</head>
<body class="antialiased" data-portal-role="admin">
<div id="sidebar-component"></div><div class="main-wrapper">
<header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Super Admin workspace</p><p class="font-semibold">Users</p></div><span class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">User management</span></header>
<main class="mx-auto w-full max-w-6xl flex-1 p-5 lg:p-8">
    <section class="mb-6 flex flex-wrap items-end justify-between gap-4"><div><h1 class="font-heading text-3xl font-bold">Users</h1><p class="mt-1 text-sm text-bmjs-muted">Create users, manage roles, and reset passwords.</p></div><button id="add-account" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Add user</button></section>
    <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div><div id="notice" class="mb-5 hidden rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800" role="status"></div>
    <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium"><div class="flex flex-wrap items-end gap-3 border-b border-gray-100 bg-gray-50/60 p-5">
        <label class="block text-sm font-semibold">Search users
            <input id="account-search" type="search" placeholder="Name or username" class="mt-1 block w-full rounded-xl border border-gray-200 bg-white px-3 py-2 font-normal">
        </label>
        <label class="block text-sm font-semibold">Role
            <select id="account-role-filter" class="mt-1 block rounded-xl border border-gray-200 bg-white px-3 py-2 font-normal">
                <option value="">All roles</option><?php foreach (Auth::ROLE_LABELS as $role => $label): ?>
                <option value="<?= htmlspecialchars($role) ?>"><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <p id="account-count" class="pb-2 text-sm text-bmjs-muted" role="status"></p>
    </div><div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="bg-gray-50 text-xs uppercase tracking-wide text-bmjs-muted"><tr><th class="px-5 py-3">Name / Username</th><th class="px-5 py-3">Role</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Access state</th><th class="px-5 py-3 text-right">Actions</th></tr></thead><tbody id="account-rows" class="divide-y divide-gray-100"></tbody></table></div><div id="empty-state" class="hidden p-10 text-center text-sm text-bmjs-muted">No users found.</div></section>
    <p class="mt-4 rounded-xl border border-amber-100 bg-amber-50 p-4 text-xs leading-5 text-amber-900">Temporary passwords are set by a Super Admin and must be delivered to the user through a trusted channel.</p>
</main><div id="footer-component"></div></div>
<dialog id="account-dialog" class="w-[calc(100%-2rem)] max-w-lg rounded-2xl p-0 shadow-2xl backdrop:bg-slate-950/50"><form id="account-form" class="space-y-5 p-6"><div><h2 id="dialog-title" class="font-heading text-xl font-bold">Add user</h2><p id="password-help" class="mt-1 text-sm text-bmjs-muted">Set a temporary password the user can change after signing in.</p></div><input id="account-id" type="hidden"><label class="block text-sm font-semibold">Display name<input id="account-name" required maxlength="150" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal" placeholder="Full name"></label><label class="block text-sm font-semibold">Username<input id="account-username" required maxlength="80" pattern="[A-Za-z0-9._\-]{3,80}" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal" placeholder="teacher.username"></label><label class="block text-sm font-semibold">Role<select id="account-role" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"><?php foreach (Auth::ROLE_LABELS as $role => $label): ?>
                <option value="<?= htmlspecialchars($role) ?>"><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?></select></label>
<fieldset id="account-workspaces" hidden class="account-workspaces">
  <legend>Additional workspaces</legend>
  <p>Choose any other workspaces this user needs to access.</p>
  <div class="account-workspace-options">
    <label class="account-workspace-option"><input type="checkbox" name="workspace" value="admission_officer"> <span>Admissions</span></label>
    <label class="account-workspace-option"><input type="checkbox" name="workspace" value="accounts"> <span>Accounts</span></label>
    <label class="account-workspace-option"><input type="checkbox" name="workspace" value="hr"> <span>HR</span></label>
  </div>
</fieldset>
<label class="block text-sm font-semibold">Temporary password<input id="account-password" type="password" minlength="4" maxlength="4096" autocomplete="new-password" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2.5 font-normal"><span id="password-hint" class="mt-1 block text-xs font-normal text-bmjs-muted">Required for a new user. Leave blank when editing unless resetting the password.</span></label>
<label class="flex items-center gap-2 text-sm"><input id="account-active" type="checkbox" checked> User is active</label>
<fieldset id="teacher-exit-transfer" hidden class="account-workspaces">
  <legend>Transfer active teacher duties</legend>
  <p id="teacher-duty-summary">Loading current subject, HRT, and subject-lead duties…</p>
  <label class="account-workspace-option"><input id="transfer-one-teacher" type="checkbox" checked> <span>Use one replacement for all duties</span></label>
  <div id="transfer-shared-group" class="mt-3">
    <label class="block text-sm font-semibold">Replacement teacher
      <select id="transfer-shared-teacher" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"></select>
    </label>
  </div>
  <div id="transfer-per-duty" hidden class="mt-3 grid gap-3">
    <label class="block text-sm font-semibold">Subject assignments replacement
      <select id="transfer-subject-teacher" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"></select>
    </label>
    <label class="block text-sm font-semibold">HRT replacement
      <select id="transfer-hrt-teacher" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"></select>
    </label>
    <label class="block text-sm font-semibold">Subject-lead replacement
      <select id="transfer-lead-teacher" class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 font-normal"></select>
    </label>
  </div>
</fieldset>
<div id="form-error" class="hidden text-sm text-red-700" role="alert"></div><div class="flex justify-end gap-2"><button id="cancel-dialog" type="button" class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-semibold">Cancel</button><button type="submit" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white">Save user</button></div></form></dialog>
<script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script><script src="components/admin-accounts.js?v=<?= filemtime(__DIR__ . '/components/admin-accounts.js') ?>"></script></body></html>
