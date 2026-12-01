<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Settings</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --sidebar-width-expanded: 280px; --sidebar-width-collapsed: 88px; --sidebar-transition: 0.4s cubic-bezier(0.2, 0.8, 0.2, 1); }
        body { background-color: #f6f5fa; overflow-x: hidden; color: #28223a; }
        .main-wrapper { margin-left: var(--sidebar-width-expanded); transition: margin-left var(--sidebar-transition); min-height: 100vh; display: flex; flex-direction: column; }
        body.sidebar-collapsed .main-wrapper { margin-left: var(--sidebar-width-collapsed); }
        @media (max-width: 1023px) { .main-wrapper, body.sidebar-collapsed .main-wrapper { margin-left: 0; } }
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>
<body class="antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-[80px] items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p><p class="font-semibold">Settings</p></div>
            <span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span>
        </header>
        <main class="mx-auto w-full max-w-5xl flex-1 p-5 lg:p-8">
            <section class="mb-6">
                <h1 class="font-heading text-3xl font-bold tracking-tight">Settings</h1>
                <p class="mt-1 text-sm text-bmjs-muted">Personalize the portal's appearance and accessibility preferences across your pages.</p>
            </section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <div id="save-notice" class="mb-5 hidden rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status" aria-live="polite"></div>

            <form id="preferences-form" class="settings-card rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium sm:p-6">
                <div class="mb-5 flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-bmjs-maroon/5 text-bmjs-maroon"><i class="fa-solid fa-sliders" aria-hidden="true"></i></span>
                    <div><h2 class="font-heading text-lg font-bold">Appearance & accessibility</h2><p class="text-sm text-bmjs-muted">These preferences apply throughout the teacher portal in this browser.</p></div>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label for="theme-choice" class="rounded-xl border border-gray-100 p-4">
                        <span class="block font-semibold">Color theme</span>
                        <span class="mt-1 block text-sm text-bmjs-muted">Choose a light or dark appearance for all portal pages.</span>
                        <select id="theme-choice" class="mt-3 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-bmjs-maroon">
                            <option value="light">Light</option>
                            <option value="dark">Dark</option>
                        </select>
                    </label>
                    <label for="font-size-choice" class="rounded-xl border border-gray-100 p-4">
                        <span class="block font-semibold">Text size</span>
                        <span class="mt-1 block text-sm text-bmjs-muted">Make text easier to read across the portal.</span>
                        <select id="font-size-choice" class="mt-3 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-bmjs-maroon">
                            <option value="standard">Standard</option>
                            <option value="large">Large</option>
                        </select>
                    </label>
                    <label class="flex cursor-pointer items-start justify-between gap-4 rounded-xl border border-gray-100 p-4 sm:col-span-2">
                        <span><span class="block font-semibold">Reduce motion</span><span class="mt-1 block text-sm text-bmjs-muted">Minimize animations and transition effects on every page.</span></span>
                        <input id="reduce-motion" type="checkbox" class="mt-1 h-4 w-4 accent-bmjs-maroon">
                    </label>
                </div>
                <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-gray-100 pt-5">
                    <button id="reset-preferences" type="button" class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Reset preferences</button>
                    <button type="submit" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white hover:bg-bmjs-accent">Save preferences</button>
                </div>
            </form>
            <p class="mt-4 text-xs text-bmjs-muted">Preferences are saved in this browser and apply to all teacher pages on this device. They do not change account details.</p>
        </main>
        <div id="footer-component"></div>
    </div>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script>
        (() => {
            const reduceMotion = document.getElementById('reduce-motion');
            const themeChoice = document.getElementById('theme-choice');
            const fontSizeChoice = document.getElementById('font-size-choice');
            const notice = document.getElementById('save-notice');
            const showNotice = message => {
                notice.textContent = message;
                notice.classList.remove('hidden');
                window.setTimeout(() => notice.classList.add('hidden'), 3500);
            };
            const formPreferences = () => ({
                theme: themeChoice.value,
                fontSize: fontSizeChoice.value,
                reduceMotion: reduceMotion.checked
            });
            const displayPreferences = preferences => {
                themeChoice.value = preferences.theme;
                fontSizeChoice.value = preferences.fontSize;
                reduceMotion.checked = preferences.reduceMotion;
                window.BmjsPreferences.apply(preferences);
            };
            const loadAcademicYear = async () => {
                try {
                    const response = await fetch('api.php?path=bootstrap', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                    if (!response.ok) throw new Error(`Academic year could not be loaded (${response.status}).`);
                    const setup = await response.json();
                    if (!setup.academic_year?.name) throw new Error(setup.error || 'No active academic year is configured.');
                    document.getElementById('year-badge').textContent = setup.academic_year.name;
                } catch (error) {
                    const pageError = document.getElementById('page-error');
                    pageError.textContent = error.message || 'Settings could not be loaded.';
                    pageError.classList.remove('hidden');
                }
            };
            document.getElementById('preferences-form').addEventListener('submit', event => {
                event.preventDefault();
                try {
                    window.BmjsPreferences.save(formPreferences());
                    showNotice('Preferences saved and applied across the teacher portal.');
                } catch (error) {
                    const pageError = document.getElementById('page-error');
                    pageError.textContent = 'Preferences could not be saved. Check browser storage permissions and try again.';
                    pageError.classList.remove('hidden');
                }
            });
            document.getElementById('reset-preferences').addEventListener('click', () => {
                try {
                    const defaults = window.BmjsPreferences.reset();
                    displayPreferences(defaults);
                    showNotice('Preferences reset across the teacher portal.');
                } catch (error) {
                    const pageError = document.getElementById('page-error');
                    pageError.textContent = 'Preferences could not be reset. Check browser storage permissions and try again.';
                    pageError.classList.remove('hidden');
                }
            });
            const savedPreferences = window.BmjsPreferences.read();
            displayPreferences(savedPreferences);
            [themeChoice, fontSizeChoice, reduceMotion].forEach(control => {
                control.addEventListener('change', () => window.BmjsPreferences.apply(formPreferences()));
            });
            loadAcademicYear();
        })();
    </script>
</body>
</html>
