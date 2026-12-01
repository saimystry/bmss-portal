<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | My Teaching</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-width-expanded: 280px;
            --sidebar-width-collapsed: 88px;
            --sidebar-transition: 0.4s cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        body { background-color: #f6f5fa; overflow-x: hidden; }
        .main-wrapper {
            margin-left: var(--sidebar-width-expanded);
            transition: margin-left var(--sidebar-transition);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        body.sidebar-collapsed .main-wrapper { margin-left: var(--sidebar-width-collapsed); }
        @media (max-width: 1023px) {
            .main-wrapper, body.sidebar-collapsed .main-wrapper { margin-left: 0; }
        }
        .assignment-card { animation: card-enter 240ms ease-out both; }
        @keyframes card-enter {
            from { opacity: 0; transform: translateY(5px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .assignment-card { animation: none; }
        }
    </style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>
<body class="text-bmjs-text antialiased">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-[88px] items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/80 px-6 backdrop-blur-md lg:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p>
                <p class="font-semibold text-bmjs-text">My Teaching</p>
            </div>
            <span class="inline-flex items-center gap-2 rounded-full border border-blue-100 bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700">
                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                Read only
            </span>
        </header>

        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <h1 class="font-heading text-3xl font-bold tracking-tight text-bmjs-text">My Teaching</h1>
                    <p class="mt-1 text-sm text-bmjs-muted">Your assigned classes, sections, and subjects.</p>
                </div>
                <span class="inline-flex items-center gap-2 self-start rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-bmjs-text shadow-sm sm:self-auto">
                    <i class="fa-regular fa-calendar text-bmjs-maroon" aria-hidden="true"></i>
                    <span id="academic-year">Academic year</span>
                </span>
            </section>

            <section class="mb-5 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-bmjs-border bg-white px-4 py-3 shadow-sm" aria-label="Teaching assignment summary">
                <p class="text-sm text-bmjs-muted"><span id="grade-count" class="font-bold text-bmjs-text" aria-live="polite">-</span> grades</p>
                <span class="hidden h-4 border-l border-gray-200 sm:block" aria-hidden="true"></span>
                <p class="text-sm text-bmjs-muted"><span id="section-count" class="font-bold text-bmjs-text" aria-live="polite">-</span> sections</p>
                <span class="hidden h-4 border-l border-gray-200 sm:block" aria-hidden="true"></span>
                <p class="text-sm text-bmjs-muted"><span id="subject-count" class="font-bold text-bmjs-text" aria-live="polite">-</span> subjects</p>
                <p id="teacher-name" class="ml-auto text-sm font-semibold text-bmjs-maroon">Assignments for your account</p>
            </section>

            <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium" aria-labelledby="tree-heading">
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-4">
                    <div>
                        <h2 id="tree-heading" class="font-heading text-lg font-bold text-bmjs-text">Your assignment tree</h2>
                        <p class="mt-1 text-xs text-bmjs-muted">Grade <span aria-hidden="true">/</span> Section <span aria-hidden="true">/</span> Subject</p>
                    </div>
                    <span class="hidden h-9 w-9 items-center justify-center rounded-xl bg-bmjs-maroon/5 text-bmjs-maroon sm:flex">
                        <i class="fa-solid fa-diagram-project" aria-hidden="true"></i>
                    </span>
                </div>
                <div id="tree-error" class="hidden m-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
                <div id="assignment-tree" class="grid grid-cols-1 gap-4 p-4 sm:p-5 xl:grid-cols-2" aria-label="My assigned classes, sections, and subjects"></div>
                <div id="empty-state" class="hidden px-5 py-14 text-center">
                    <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-400">
                        <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                    </div>
                    <p class="font-semibold text-bmjs-text">No teaching assignments found</p>
                    <p class="mt-1 text-sm text-bmjs-muted">Ask an administrator to review your subject and section assignments.</p>
                </div>
                <div class="border-t border-gray-100 px-5 py-3 text-xs text-bmjs-muted">
                    Only classes, sections, and subjects assigned to this teacher are shown.
                </div>
            </section>
            <div id="page-error" class="mt-6 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
        </main>
        <div id="footer-component"></div>
    </div>

    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script>
        (() => {
            const tree = document.getElementById('assignment-tree');
            const emptyState = document.getElementById('empty-state');
            const pageError = document.getElementById('page-error');
            const assignmentKey = item =>
                [item.class_id, item.section, item.subject_id].join('|');

            const createIcon = (className) => {
                const icon = document.createElement('i');
                icon.className = className;
                icon.setAttribute('aria-hidden', 'true');
                return icon;
            };

            const renderTree = (setup) => {
                const teacher = setup.teachers.find(item => item.id === setup.current_teacher_id);
                if (!teacher) {
                    throw new Error('The signed-in teacher is missing from the active teaching assignments.');
                }
                const subjectsById = new Map(setup.subjects.map(subject => [subject.id, subject]));
                const classesById = new Map(setup.classes.map(classItem => [classItem.id, classItem]));
                const treeData = new Map();
                const seenAssignments = new Set();

                setup.assignments
                    .filter(assignment => assignment.teacher_id === teacher.id)
                    .forEach(assignment => {
                        const classItem = classesById.get(assignment.class_id);
                        const subject = subjectsById.get(assignment.subject_id);
                        if (!classItem || !subject || !classItem.sections.includes(assignment.section)) {
                            throw new Error('A teacher assignment refers to a missing class, section, or subject.');
                        }
                        const key = assignmentKey(assignment);
                        if (seenAssignments.has(key)) {
                            throw new Error('The academic setup contains a duplicate teacher assignment.');
                        }
                        seenAssignments.add(key);

                        if (!treeData.has(classItem.id)) treeData.set(classItem.id, new Map());
                        const sections = treeData.get(classItem.id);
                        if (!sections.has(assignment.section)) sections.set(assignment.section, []);
                        sections.get(assignment.section).push(subject);
                    });

                const sortedClasses = [...treeData.entries()].sort((a, b) => {
                    const classA = classesById.get(a[0]);
                    const classB = classesById.get(b[0]);
                    return setup.classes.indexOf(classA) - setup.classes.indexOf(classB);
                });
                let sectionTotal = 0;
                const subjectIds = new Set();

                tree.replaceChildren();
                sortedClasses.forEach(([classId, sections], classIndex) => {
                    const classItem = classesById.get(classId);
                    const classNode = document.createElement('article');
                    classNode.className = 'assignment-card overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm';
                    classNode.style.animationDelay = `${classIndex * 60}ms`;

                    const classHeader = document.createElement('div');
                    classHeader.className = 'flex items-center gap-3 border-b border-gray-100 bg-gradient-to-r from-bmjs-maroon/5 to-white px-4 py-4';
                    const classIconWrap = document.createElement('span');
                    classIconWrap.className = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-bmjs-maroon shadow-sm ring-1 ring-gray-100';
                    classIconWrap.append(createIcon('fa-solid fa-school'));
                    const classDetails = document.createElement('div');
                    classDetails.className = 'min-w-0';
                    const className = document.createElement('h3');
                    className.className = 'font-heading text-lg font-bold text-bmjs-text';
                    className.textContent = classItem.name;
                    const classSubtitle = document.createElement('p');
                    classSubtitle.className = 'text-xs text-bmjs-muted';
                    classSubtitle.textContent = `${sections.size} assigned ${sections.size === 1 ? 'section' : 'sections'}`;
                    classDetails.append(className, classSubtitle);
                    classHeader.append(classIconWrap, classDetails);
                    classNode.append(classHeader);

                    const sectionList = document.createElement('div');
                    sectionList.className = 'divide-y divide-gray-100 px-4';
                    [...sections.entries()]
                        .sort((a, b) => {
                            const order = classItem.sections;
                            return order.indexOf(a[0]) - order.indexOf(b[0]);
                        })
                        .forEach(([sectionName, subjects]) => {
                            sectionTotal++;
                            subjects.sort((a, b) => a.name.localeCompare(b.name));
                            subjects.forEach(subject => subjectIds.add(subject.id));
                            const sectionNode = document.createElement('section');
                            sectionNode.className = 'py-4';
                            const sectionHeader = document.createElement('div');
                            sectionHeader.className = 'mb-3 flex items-center gap-2';
                            sectionHeader.append(createIcon('fa-solid fa-people-group text-sm text-bmjs-accent'));
                            const sectionLabel = document.createElement('h4');
                            sectionLabel.className = 'text-sm font-bold text-bmjs-text';
                            sectionLabel.textContent = `Section ${sectionName}`;
                            const subjectCount = document.createElement('span');
                            subjectCount.className = 'ml-auto rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600';
                            subjectCount.textContent = String(subjects.length);
                            sectionHeader.append(sectionLabel, subjectCount);

                            const subjectList = document.createElement('ul');
                            subjectList.className = 'flex flex-wrap gap-2';
                            subjects.forEach(subject => {
                                const subjectNode = document.createElement('li');
                                subjectNode.className = 'inline-flex items-center gap-2 rounded-lg border border-bmjs-maroon/10 bg-bmjs-maroon/[0.035] px-3 py-2 text-xs font-medium text-gray-700';
                                subjectNode.append(createIcon('fa-solid fa-book-open text-[10px] text-bmjs-maroon'));
                                const subjectLabel = document.createElement('span');
                                subjectLabel.textContent = subject.name;
                                subjectNode.append(subjectLabel);
                                subjectList.append(subjectNode);
                            });
                            sectionNode.append(sectionHeader, subjectList);
                            sectionList.append(sectionNode);
                        });
                    classNode.append(sectionList);
                    tree.append(classNode);
                });

                const gradeTotal = treeData.size;
                document.getElementById('academic-year').textContent = `Academic year ${setup.academic_year}`;
                document.getElementById('teacher-name').textContent = `Assigned to ${teacher.name}`;
                document.getElementById('grade-count').textContent = String(gradeTotal);
                document.getElementById('section-count').textContent = String(sectionTotal);
                document.getElementById('subject-count').textContent = String(subjectIds.size);
                emptyState.classList.toggle('hidden', gradeTotal !== 0);
                tree.classList.toggle('hidden', gradeTotal === 0);
            };

            const loadAssignments = async () => {
                try {
                    const responses = await Promise.all([
                        fetch('api.php?path=auth/me', { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
                        fetch('api.php?path=teachers/assignments', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                    ]);
                    const [identity, data] = await Promise.all(responses.map(response => response.json()));
                    const failed = responses.find(response => !response.ok);
                    if (failed) throw new Error(identity.error || data.error || `Teaching assignments could not be loaded (${failed.status}).`);
                    if (!identity.user || !Array.isArray(data.assignments)) throw new Error('The assignments API returned invalid data.');
                    const classesById = new Map();
                    const subjectsById = new Map();
                    const assignments = data.assignments.map(item => {
                        const classId = String(item.class_id);
                        const subjectId = String(item.subject_id);
                        if (!classesById.has(classId)) classesById.set(classId, { id: classId, name: item.class_name, sections: [] });
                        const classItem = classesById.get(classId);
                        if (!classItem.sections.includes(item.section_name)) classItem.sections.push(item.section_name);
                        subjectsById.set(subjectId, { id: subjectId, name: item.subject_name });
                        return {
                            teacher_id: String(item.teacher_id),
                            class_id: classId,
                            section: item.section_name,
                            subject_id: subjectId
                        };
                    });
                    const setup = {
                        academic_year: data.academic_year?.name || 'Not configured',
                        current_teacher_id: String(identity.user.id),
                        classes: [...classesById.values()],
                        subjects: [...subjectsById.values()],
                        teachers: [{ id: String(identity.user.id), name: identity.user.name }],
                        assignments
                    };
                    renderTree(setup);
                } catch (error) {
                    pageError.textContent = error.message || 'Teaching assignments could not be loaded.';
                    pageError.classList.remove('hidden');
                    tree.replaceChildren();
                    tree.classList.add('hidden');
                    emptyState.classList.add('hidden');
                }
            };

            loadAssignments();
        })();
    </script>
</body>
</html>
