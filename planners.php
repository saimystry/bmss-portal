<?php
declare(strict_types=1);
require_once __DIR__ . '/app/page-guard.php';
$canManagePlanners = in_array($user['role'], ['curriculum_team', 'super_admin'], true);
$isCurriculum = $user['role'] === 'curriculum_team';
$isSharePage = $canManagePlanners && ($_GET['share'] ?? null) === '1';
$pageTitle = $isSharePage ? 'Share a Planner' : 'Planner Library';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $pageTitle ?> | Benchmark School System, Westridge Campus</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
    <link rel="stylesheet" href="assets/css/planners.css?v=<?= filemtime(__DIR__ . '/assets/css/planners.css') ?>">
    <?php if ($isCurriculum): ?>
        <link rel="stylesheet" href="assets/css/curriculum.css?v=<?= filemtime(__DIR__ . '/assets/css/curriculum.css') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="portal-workspace<?= $isCurriculum ? ' curriculum-workspace' : '' ?>" data-portal-role="<?= in_array($user['role'], ['admin', 'super_admin'], true) ? 'admin' : ($user['role'] === 'teacher' ? 'teacher' : 'campus') ?>">
<div id="sidebar-component"></div>
<div class="main-wrapper">

    <main class="planner-main">
        <?php if ($isCurriculum): ?>
        <header class="curriculum-hero">
            <div>
                <p class="curriculum-context">Westridge Campus <span aria-hidden="true">/</span> Curriculum Team</p>
                <h1><?= $pageTitle ?></h1>
                <p><?= $isSharePage ? 'Upload a PDF and choose the classes, sections, and subjects that should receive it.' : 'Find shared planners, open their PDFs, or withdraw them from teacher access.' ?></p>
            </div>
            <div class="curriculum-hero-actions">
                <span class="curriculum-year"><i class="fa-regular fa-calendar" aria-hidden="true"></i><span id="planner-year">Academic year</span></span>
                <?php if ($isSharePage): ?>
                    <a class="planner-button" href="planners.php">Open planner library</a>
                <?php else: ?>
                    <a class="planner-button" href="planners.php?share=1"><i class="fa-solid fa-plus" aria-hidden="true"></i> Share a planner</a>
                <?php endif; ?>
            </div>
        </header>
        <?php else: ?>
        <header class="planner-heading"><div class="planner-heading-icon"><i class="fa-solid fa-book" aria-hidden="true"></i></div>
            <div>
                <p class="text-sm font-semibold text-bmjs-muted">Benchmark School System · Westridge Campus</p>
                <h1 class="font-heading text-3xl font-bold"><?= $pageTitle ?></h1>
                <p id="planner-year" class="text-sm text-bmjs-muted"></p>
            </div>
            <?php if ($isSharePage): ?>
                <a class="planner-button planner-button-secondary" href="planners.php">Open planner library</a>
            <?php elseif ($user['role'] === 'super_admin'): ?>
                <a class="planner-button" href="planners.php?share=1">Share a planner</a>
            <?php endif; ?>
        </header>
        <?php endif; ?>
        <p id="planner-message" role="status" class="<?= $isCurriculum ? 'curriculum-status' : 'text-sm font-semibold text-bmjs-maroon' ?>"></p>
        <?php if (in_array($user['role'], ['teacher', 'admin'], true)): ?>
        <p class="text-sm text-bmjs-muted">Open planners with the protected Windows viewer. <a href="viewer-download/PlannerVaultViewerSetup.exe">Install the viewer</a></p>
        <?php endif; ?>
        <?php if ($isSharePage): ?>
        <section class="planner-panel curriculum-panel" aria-label="Planner upload">
            <form id="planner-upload" class="planner-form">
                <?php if ($isCurriculum): ?><h2>Planner details</h2><?php endif; ?>
                <label class="block font-semibold">Title
                    <input name="title" maxlength="150" required class="mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2">
                </label>
                <label class="block font-semibold">Planner PDF
                    <input name="pdf" type="file" accept="application/pdf,.pdf" aria-describedby="planner-file-help" required class="mt-1 block w-full">
                </label>
                <p id="planner-file-help" class="text-sm text-bmjs-muted">PDF only · Up to 20 MB</p>
                <fieldset class="planner-audience">
                    <legend class="font-semibold">Audience</legend>
                    <div class="planner-selects">
                        <label>Class<select id="planner-class" data-option-search="Search classes"></select></label>
                        <label>Section<select id="planner-section" data-option-search="Search sections"></select></label>
                        <label>Subject<select id="planner-subject" data-option-search="Search subjects"></select></label>
                    </div>
                    <button id="planner-add-target" class="planner-button planner-button-secondary" type="button" disabled>Add to audience</button>
                    <?php if ($isCurriculum): ?>
                        <p id="planner-audience-summary" class="mt-2 text-sm text-bmjs-muted" role="status">Add at least one class, section, and subject.</p>
                    <?php endif; ?>
                    <div id="planner-targets" class="planner-classes" aria-live="polite"></div>
                </fieldset>
                <button type="submit" disabled class="planner-button">Share planner</button>
            </form>
        </section>
        <?php else: ?>
        <section class="planner-panel curriculum-panel">
            <div class="planner-library-heading"><h2 class="font-heading text-xl font-bold"><?= $isCurriculum ? 'Shared planners' : 'Planner library' ?></h2>
            <p id="planner-count" class="text-sm text-bmjs-muted" aria-live="polite"></p></div>
            <?php if ($isCurriculum): ?>
            <div class="curriculum-toolbar curriculum-library-toolbar">
                <label>Search planners <input id="planner-search" type="search" placeholder="Title, class, section, or subject"></label>
                <label>Status <select id="planner-status-filter" data-option-search="Search statuses"><option value="">All statuses</option><option value="active">Active</option><option value="withdrawn">Withdrawn</option></select></label>
            </div>
            <?php else: ?>
            <label class="mt-3 block text-sm font-semibold">Search by title, class, section, or subject
                <input id="planner-search" type="search" class="mt-1 block w-full rounded-xl border border-gray-200 px-3 py-2">
            </label>
            <?php endif; ?>
            <div id="planner-list" class="planner-list"></div>
        </section>
        <?php endif; ?>
    </main>
    <div id="footer-component"></div>
</div>
    <?php if (!$isSharePage): ?>
    <dialog id="planner-viewer" aria-labelledby="planner-view-title" class="planner-viewer">
        <div class="planner-view-toolbar">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="planner-view-title" class="font-heading text-xl font-bold"></h2>
            <form method="dialog"><button class="rounded-lg border border-gray-200 px-3 py-2">Close</button></form>
        </div>
        <div class="my-3 flex flex-wrap items-center gap-3">
            <button id="planner-prev" type="button" class="planner-button planner-button-secondary">Previous</button>
            <p id="planner-page-status" class="text-sm" role="status"></p>
            <button id="planner-next" type="button" class="planner-button planner-button-secondary">Next</button>
        </div>
        </div>
        <img id="planner-image" alt="" draggable="false" class="mx-auto max-w-full">
    </dialog>
    <?php endif; ?>
    <?php if ($user['role'] === 'teacher'): ?>
    <dialog id="planner-feedback" aria-labelledby="planner-feedback-heading" class="planner-feedback-dialog rounded-2xl p-5 shadow-2xl">
        <h2 id="planner-feedback-heading" class="font-heading text-xl font-bold">Planner feedback</h2>
        <p id="planner-feedback-title" class="mt-1 text-sm text-bmjs-muted"></p>
        <form id="planner-feedback-form" class="planner-form mt-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <?php foreach ([
                    'usefulness' => 'How satisfied are you with the planner’s usefulness in class?',
                    'clarity' => 'How satisfied are you with the clarity of the instructions?',
                    'alignment' => 'How satisfied are you with how well the planner supports the learning objectives?',
                    'timing' => 'How satisfied are you with how well the activities fit the available lesson time?',
                    'materials' => 'How satisfied are you with the quality of the activities and materials?',
                ] as $field => $label): ?>
                    <label class="block text-sm font-semibold"><?= $label ?>
                        <select name="<?= $field ?>" required class="mt-1 w-full rounded-xl border border-gray-200 bg-white px-3 py-2 font-normal">
                            <option value="">Choose a rating</option>
                            <option value="5">Very satisfied</option>
                            <option value="4">Satisfied</option>
                            <option value="3">Neutral</option>
                            <option value="2">Dissatisfied</option>
                            <option value="1">Not satisfied at all</option>
                        </select>
                    </label>
                <?php endforeach; ?>
            </div>
            <label class="block text-sm font-semibold">What worked well or could improve? <span class="font-normal">(optional)</span>
                <textarea name="comment" maxlength="2000" rows="4" class="mt-1 w-full rounded-xl border border-gray-200 px-3 py-2 font-normal"></textarea>
            </label>
            <label class="flex items-center gap-2 text-sm font-semibold"><input name="is_anonymous" value="1" type="checkbox"> Send anonymously</label>
            <p class="text-xs text-bmjs-muted">Anonymous feedback hides your name from the curriculum team. Avoid identifying details in your comment.</p>
            <p id="planner-feedback-error" class="text-sm text-red-800" role="alert"></p>
            <div class="flex flex-wrap justify-end gap-2">
                <button id="planner-feedback-cancel" type="button" class="planner-button planner-button-secondary">Cancel</button>
                <button type="submit" class="planner-button">Save feedback</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . '/components/components-loader.js') ?>"></script>
    <?php if ($isCurriculum): ?>
        <script src="components/curriculum-option-search.js?v=<?= filemtime(__DIR__ . '/components/curriculum-option-search.js') ?>"></script>
    <?php endif; ?>
    <script src="components/planners.js?v=<?= filemtime(__DIR__ . '/components/planners.js') ?>"></script>
</body>
</html>
