<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Grade Analytics</title>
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
            <div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Teacher workspace</p><p class="font-semibold">Grade Analytics</p></div>
            <span id="year-badge" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-bold text-bmjs-maroon">Academic year</span>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6">
                <h1 class="font-heading text-3xl font-bold tracking-tight">Grade Analytics</h1>
                <p class="mt-1 text-sm text-bmjs-muted">Review current or historical performance for years in which you were assigned. Analytics include approved results only.</p>
            </section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>

            <section class="mb-5 rounded-2xl border border-bmjs-border bg-white p-4 shadow-premium sm:p-5">
                <div class="mb-4 flex items-center gap-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-bmjs-maroon/5 text-bmjs-maroon"><i class="fa-solid fa-filter" aria-hidden="true"></i></span>
                    <div><h2 class="font-heading font-bold">Select an assigned assessment</h2><p class="text-xs text-bmjs-muted">View combined analytics for approved results across your assigned subjects.</p></div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Academic year<select id="academic-year-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Class<select id="class-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Section<select id="section-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select></label>
                    <label class="text-xs font-bold uppercase tracking-wide text-bmjs-muted">Assessment<select id="assessment-select" class="mt-1.5 w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm font-medium normal-case tracking-normal text-bmjs-text outline-none focus:border-bmjs-maroon"></select></label>
                </div>
            </section>

            <div id="result-status" class="mb-5 flex items-start gap-3 rounded-2xl border p-5" role="status" aria-live="polite"></div>
            <section id="analytics-content" class="hidden">
                <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Students assessed</p><p id="student-count" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Class average</p><p id="class-average" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Highest score</p><p id="highest-score" class="mt-2 font-heading text-3xl font-bold">-</p></article>
                    <article class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium"><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Overall pass rate</p><p id="pass-rate" class="mt-2 font-heading text-3xl font-bold">-</p><p class="mt-1 text-xs text-bmjs-muted">Passed every numeric subject</p></article>
                </div>
                <div class="mb-5 grid grid-cols-1 gap-5 xl:grid-cols-2">
                    <section class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <h2 class="font-heading text-lg font-bold">Score distribution</h2>
                        <p class="mt-1 text-xs text-bmjs-muted">Students grouped by total percentage</p>
                        <div id="score-distribution" class="mt-5 space-y-4"></div>
                    </section>
                    <section class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <h2 class="font-heading text-lg font-bold">Overall grade breakdown</h2>
                        <p class="mt-1 text-xs text-bmjs-muted">Combined grades across subjects for each student</p>
                        <div id="grade-distribution" class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3"></div>
                    </section>
                </div>
                <section class="mb-5 rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <h2 class="font-heading text-lg font-bold">Subject-wise grade distribution and pass rate</h2>
                    <p class="mt-1 text-xs text-bmjs-muted">Subject grades and pass rates are based on each approved subject result.</p>
                    <div id="subject-grade-distribution" class="mt-5 grid grid-cols-1 gap-3 md:grid-cols-2"></div>
                </section>
                <section class="overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                    <div class="flex flex-col gap-3 border-b border-gray-100 bg-gray-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div><h2 class="font-heading text-lg font-bold">Student performance</h2><p id="approved-by" class="mt-1 text-xs text-bmjs-muted"></p></div>
                        <label class="relative w-full sm:max-w-sm"><span class="sr-only">Search students</span><i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400" aria-hidden="true"></i><input id="student-search" type="search" placeholder="Search name or admission number" class="w-full rounded-xl border border-gray-200 bg-white py-2.5 pl-9 pr-3 text-sm outline-none focus:border-bmjs-maroon"></label>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[650px] text-left">
                            <thead class="bg-white text-xs uppercase tracking-wider text-bmjs-muted"><tr class="border-b border-gray-100">
                                <th scope="col" class="px-5 py-4 font-bold">Admission number</th><th scope="col" class="px-5 py-4 font-bold">Student</th><th scope="col" class="px-5 py-4 text-center font-bold">Obtained / total marks</th><th scope="col" class="px-5 py-4 text-center font-bold">Overall percentage</th><th scope="col" class="px-5 py-4 text-center font-bold">Overall grade</th>
                            </tr></thead>
                            <tbody id="student-rows" class="divide-y divide-gray-100 text-sm"></tbody>
                        </table>
                    </div>
                    <p id="no-students" class="hidden px-5 py-8 text-center text-sm text-bmjs-muted">No students match this search.</p>
                    <div class="border-t border-gray-100 bg-gray-50/70 px-5 py-3 text-xs text-bmjs-muted"><span id="result-count" aria-live="polite"></span></div>
                </section>
            </section>
            <p class="mt-5 text-xs text-bmjs-muted">Combined analytics include approved numeric-mark results across all subjects in your assigned class sections.</p>
        </main>
        <div id="footer-component"></div>
    </div>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script>
        (() => {
            const refs = {
                yearSelect: document.getElementById('academic-year-select'),
                classSelect: document.getElementById('class-select'), sectionSelect: document.getElementById('section-select'),
                assessmentSelect: document.getElementById('assessment-select'),
                status: document.getElementById('result-status'), content: document.getElementById('analytics-content'),
                rows: document.getElementById('student-rows'), search: document.getElementById('student-search')
            };
            let setup, reportData, currentRows = [];
            const option = (value, label) => {
                const item = document.createElement('option');
                item.value = value;
                item.textContent = label;
                return item;
            };
            const gradeBandForPercentage = percentage => setup.grading_scale.find(band =>
                percentage >= Number(band.minimum_percentage)
            );
            const gradeBandForLabel = label => setup.grading_scale.find(band =>
                String(band.grade_label).trim().toUpperCase() === String(label || '').trim().toUpperCase()
            );
            const gradeBadgeClass = label => ({
                'A*': 'bg-emerald-50 text-emerald-700',
                'A': 'bg-emerald-50 text-emerald-700',
                'B': 'bg-yellow-50 text-yellow-800',
                'C': 'bg-orange-100 text-orange-800',
                'D': 'bg-red-100 text-red-800',
                'U': 'bg-yellow-600 text-white'
            })[String(label || '').trim().toUpperCase()] || 'bg-gray-100 text-gray-700';
            const styleGradeBadge = (badge, label) => {
                if (String(label || '').trim().toUpperCase() !== 'U') return;
                badge.style.cssText = 'display:inline-flex;width:26px;height:26px;padding:0;border-radius:50%;align-items:center;justify-content:center;background-color:#a16207;color:#fff;font-size:12px;font-weight:700;line-height:1';
            };
            const resultSets = () => reportData.result_sets.filter(item =>
                item.class_id === refs.classSelect.value && item.section === refs.sectionSelect.value &&
                item.assessment_key === refs.assessmentSelect.value
            );
            const showError = message => {
                const error = document.getElementById('page-error');
                error.textContent = message;
                error.classList.remove('hidden');
            };
            const displayStatus = (icon, heading, message) => {
                const content = document.createElement('div');
                content.append(heading, message);
                refs.status.replaceChildren(icon, content);
            };
            const populateAssessments = () => {
                const previous = refs.assessmentSelect.value;
                const available = reportData.result_sets.filter(item =>
                    item.class_id === refs.classSelect.value && item.section === refs.sectionSelect.value
                );
                const assessments = [...new Map(available.map(item => [item.assessment_key, item.assessment_name])).entries()];
                refs.assessmentSelect.replaceChildren();
                assessments.forEach(([id, name]) => refs.assessmentSelect.append(option(id, name)));
                if (assessments.some(([id]) => id === previous)) refs.assessmentSelect.value = previous;
            };
            const populateSections = () => {
                const previous = refs.sectionSelect.value;
                const sections = [...new Set(setup.assignments.filter(item =>
                    item.teacher_id === setup.current_teacher_id && item.class_id === refs.classSelect.value
                ).map(item => item.section))];
                refs.sectionSelect.replaceChildren();
                sections.forEach(section => {
                    const name = setup.assignments.find(item => item.section === section)?.section_name || section;
                    refs.sectionSelect.append(option(section, name));
                });
                if (sections.includes(previous)) refs.sectionSelect.value = previous;
                populateAssessments();
            };
            const populateClasses = () => {
                const classes = [...new Set(setup.assignments.filter(item => item.teacher_id === setup.current_teacher_id).map(item => item.class_id))];
                refs.classSelect.replaceChildren();
                classes.forEach(classId => {
                    const classItem = setup.classes.find(item => item.id === classId);
                    if (classItem) refs.classSelect.append(option(classId, classItem.name));
                });
                populateSections();
            };
            const renderDistribution = rows => {
                const colors = ['bg-emerald-600', 'bg-green-600', 'bg-blue-600', 'bg-indigo-600', 'bg-amber-500', 'bg-red-600'];
                const groups = setup.grading_scale.map((band, index) => {
                    const upper = setup.grading_scale[index - 1]?.minimum_percentage;
                    return {
                        label: upper === undefined
                            ? `>=${band.minimum_percentage}% - ${band.grade_label}`
                            : `${band.minimum_percentage}-<${upper}% - ${band.grade_label}`,
                        min: Number(band.minimum_percentage),
                        max: upper === undefined ? Infinity : Number(upper),
                        color: colors[index % colors.length]
                    };
                });
                const container = document.getElementById('score-distribution');
                container.replaceChildren();
                groups.forEach(group => {
                    const count = rows.filter(row => {
                        const percent = row.percentage;
                        return percent >= group.min && percent < group.max;
                    }).length;
                    const line = document.createElement('div');
                    line.className = 'grid grid-cols-[88px_1fr_28px] items-center gap-3 text-sm';
                    const label = document.createElement('span');
                    label.className = 'text-xs font-semibold text-bmjs-muted';
                    label.textContent = group.label;
                    const track = document.createElement('div');
                    track.className = 'h-2.5 overflow-hidden rounded-full bg-gray-100';
                    const bar = document.createElement('div');
                    bar.className = `h-full rounded-full ${group.color}`;
                    bar.style.width = rows.length ? `${count / rows.length * 100}%` : '0%';
                    track.append(bar);
                    const value = document.createElement('span');
                    value.className = 'text-right text-xs font-bold';
                    value.textContent = String(count);
                    line.append(label, track, value);
                    container.append(line);
                });
            };
            const renderGrades = rows => {
                const counts = new Map();
                rows.forEach(row => {
                    const grade = row.grade || gradeBandForPercentage(row.percentage)?.grade_label || 'Ungraded';
                    counts.set(grade, (counts.get(grade) || 0) + 1);
                });
                const container = document.getElementById('grade-distribution');
                container.replaceChildren();
                [...counts.entries()].sort(([a], [b]) => a.localeCompare(b)).forEach(([grade, count]) => {
                    const card = document.createElement('div');
                    card.className = 'rounded-xl border border-gray-100 bg-gray-50 p-4';
                    const label = document.createElement('p');
                    label.className = 'text-xs font-semibold text-bmjs-muted';
                    if (grade.toUpperCase() === 'U') {
                        label.append('Grade ');
                        const badge = document.createElement('span');
                        badge.className = 'ml-1 rounded-full';
                        badge.textContent = 'U';
                        styleGradeBadge(badge, 'U');
                        label.append(badge);
                    } else {
                        label.textContent = grade === 'Ungraded' ? grade : `Grade ${grade}`;
                    }
                    const value = document.createElement('p');
                    value.className = 'mt-1 font-heading text-2xl font-bold';
                    value.textContent = String(count);
                    card.append(label, value);
                    container.append(card);
                });
            };
            const renderSubjectGrades = subjectStats => {
                const container = document.getElementById('subject-grade-distribution');
                container.replaceChildren();
                const gradeBands = [...setup.grading_scale].sort((a, b) =>
                    Number(b.minimum_percentage) - Number(a.minimum_percentage)
                );
                [...subjectStats.values()]
                    .sort((a, b) => a.name.localeCompare(b.name))
                    .forEach(subject => {
                        const card = document.createElement('article');
                        card.className = 'rounded-xl border border-gray-100 bg-gray-50/70 p-4';
                        const header = document.createElement('div');
                        header.className = 'flex flex-wrap items-start justify-between gap-2';
                        const title = document.createElement('h3');
                        title.className = 'font-semibold text-bmjs-text';
                        title.textContent = subject.name;
                        const passRate = document.createElement('span');
                        passRate.className = 'rounded-full bg-white px-3 py-1 text-xs font-bold text-bmjs-maroon';
                        passRate.textContent = `Pass rate ${Math.round(subject.passed / subject.assessed * 100)}%`;
                        header.append(title, passRate);
                        const passedDetail = document.createElement('p');
                        passedDetail.className = 'mt-1 text-xs text-bmjs-muted';
                        passedDetail.textContent = `${subject.passed} of ${subject.assessed} students passed`;
                        const grades = document.createElement('div');
                        grades.className = 'mt-3 flex flex-wrap gap-2';
                        gradeBands.forEach(band => {
                            const grade = document.createElement('span');
                            grade.className = `rounded-full px-2.5 py-1 text-xs font-semibold ${gradeBadgeClass(band.grade_label)}`;
                            grade.textContent = `${band.grade_label}: ${subject.grades.get(band.grade_label) || 0}`;
                            grades.append(grade);
                        });
                        const ungraded = subject.grades.get('Ungraded') || 0;
                        if (ungraded) {
                            const grade = document.createElement('span');
                            grade.className = 'rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700';
                            grade.textContent = `Ungraded: ${ungraded}`;
                            grades.append(grade);
                        }
                        card.append(header, passedDetail, grades);
                        container.append(card);
                    });
            };
            const renderRows = () => {
                const query = refs.search.value.trim().toLocaleLowerCase();
                const filtered = currentRows.filter(row => `${row.student.full_name} ${row.student.admission_number}`.toLocaleLowerCase().includes(query));
                refs.rows.replaceChildren();
                filtered.forEach(row => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-gray-50/70';
                    [row.student.admission_number, row.student.full_name, `${row.total} / ${row.maximum}`, `${Math.round(row.percentage)}%`, row.grade || '-'].forEach((value, index) => {
                        const td = document.createElement('td');
                        td.className = index === 0 || index === 1 ? 'px-5 py-4' : 'px-5 py-4 text-center';
                        if (index === 2 || index === 3) td.classList.add('font-bold');
                        if (index === 4 && value !== '-') {
                            const badge = document.createElement('span');
                            badge.className = String(value).trim().toUpperCase() === 'U'
                                ? 'rounded-full'
                                : `rounded-full px-2.5 py-1 text-xs font-bold ${gradeBadgeClass(value)}`;
                            badge.textContent = value;
                            styleGradeBadge(badge, value);
                            td.append(badge);
                        } else {
                            td.textContent = value;
                        }
                        tr.append(td);
                    });
                    refs.rows.append(tr);
                });
                document.getElementById('no-students').classList.toggle('hidden', filtered.length !== 0);
                document.getElementById('result-count').textContent = `${filtered.length} of ${currentRows.length} students`;
            };
            const refresh = () => {
                currentRows = [];
                refs.rows.replaceChildren();
                refs.content.classList.add('hidden');
                document.getElementById('page-error').classList.add('hidden');
                const selected = resultSets();
                const approved = selected.length > 0;
                refs.status.className = 'mb-5 flex items-start gap-3 rounded-2xl border p-5';
                const icon = document.createElement('i');
                const heading = document.createElement('h2');
                heading.className = 'font-heading font-bold';
                const text = document.createElement('p');
                text.className = 'mt-1 text-sm';
                if (!approved) {
                    refs.status.classList.add('border-gray-200', 'bg-white');
                    icon.className = 'fa-solid fa-lock mt-0.5 text-gray-500';
                    heading.textContent = 'Analytics not available';
                    text.textContent = 'There are no approved results for this assessment and class section yet.';
                    displayStatus(icon, heading, text);
                    return;
                }
                const students = new Map();
                const subjectStats = new Map();
                const valid = selected.every(result => {
                    const formativeMaximum = Number(result.formative_max || 0);
                    const summativeMaximum = Number(result.summative_max || 0);
                    if (!Array.isArray(result.records) || formativeMaximum + summativeMaximum <= 0) return false;
                    return result.records.every(record => {
                        const maximum = record.eligible_maximum ?? formativeMaximum + summativeMaximum;
                        const formative = Number(record.formative);
                        const summative = Number(record.summative);
                        const effectivePercentage = record.effective_percentage;
                        if (!Number.isFinite(formative) || formative < 0 || formative > formativeMaximum ||
                            !Number.isFinite(summative) || summative < 0 || summative > summativeMaximum ||
                            (effectivePercentage !== null && (!Number.isFinite(effectivePercentage) || effectivePercentage < 0 || effectivePercentage > 100))) return false;
                        const studentId = record.student_id;
                        if (!students.has(studentId)) students.set(studentId, {
                            student: { full_name: record.full_name, admission_number: record.admission_number },
                            total: 0,
                            maximum: 0,
                            failed: false
                        });
                        const student = students.get(studentId);
                        const subjectPercentage = effectivePercentage ?? ((formative + summative) / maximum * 100);
                        student.total += maximum * subjectPercentage / 100;
                        student.maximum += maximum;
                        const subjectGrade = gradeBandForLabel(record.grade) ||
                            gradeBandForPercentage(subjectPercentage);
                        if (!subjectGrade || !subjectGrade.is_passing) student.failed = true;
                        if (!subjectStats.has(result.subject_id)) subjectStats.set(result.subject_id, {
                            name: result.subject_name,
                            assessed: 0,
                            passed: 0,
                            grades: new Map()
                        });
                        const stats = subjectStats.get(result.subject_id);
                        stats.assessed++;
                        if (subjectGrade?.is_passing) stats.passed++;
                        const gradeLabel = subjectGrade?.grade_label || 'Ungraded';
                        stats.grades.set(gradeLabel, (stats.grades.get(gradeLabel) || 0) + 1);
                        return true;
                    });
                });
                if (!valid) {
                    showError('This approved result is incomplete or invalid. Analytics are hidden until its data is corrected.');
                    icon.className = 'fa-solid fa-triangle-exclamation mt-0.5 text-red-700';
                    heading.textContent = 'Analytics unavailable';
                    text.textContent = 'The approved result data failed validation.';
                    refs.status.classList.add('border-red-200', 'bg-red-50');
                    refs.status.replaceChildren(icon, Object.assign(document.createElement('div'), {appendChild: heading}));
                    refs.status.lastElementChild.append(text);
                    return;
                }
                currentRows = [...students.values()].filter(row => row.maximum > 0).map(row => {
                    const percentage = row.total / row.maximum * 100;
                    const gradeBand = gradeBandForPercentage(percentage);
                    return { ...row, percentage, grade: gradeBand?.grade_label || null };
                });
                if (!currentRows.length) {
                    refs.status.classList.add('border-gray-200', 'bg-white');
                    icon.className = 'fa-solid fa-lock mt-0.5 text-gray-500';
                    heading.textContent = 'Analytics not available';
                    text.textContent = 'No numeric marks are available for this assessment.';
                    displayStatus(icon, heading, text);
                    return;
                }
                const average = currentRows.reduce((sum, row) => sum + row.percentage, 0) / currentRows.length;
                const passed = currentRows.filter(row => !row.failed).length;
                document.getElementById('student-count').textContent = String(currentRows.length);
                document.getElementById('class-average').textContent = `${average.toFixed(2)}%`;
                document.getElementById('highest-score').textContent = `${Math.max(...currentRows.map(row => row.percentage)).toFixed(2)}%`;
                document.getElementById('pass-rate').textContent = `${(passed / currentRows.length * 100).toFixed(0)}%`;
                const approvers = [...new Set(selected.map(item => item.approved_by).filter(Boolean))];
                document.getElementById('approved-by').textContent =
                    `Combined analytics across ${selected.length} approved subject${selected.length === 1 ? '' : 's'}${approvers.length ? ` · Approved by ${approvers.join(', ')}` : ''}`;
                refs.search.value = '';
                renderDistribution(currentRows);
                renderGrades(currentRows);
                renderSubjectGrades(subjectStats);
                renderRows();
                refs.status.classList.add('border-emerald-200', 'bg-emerald-50');
                icon.className = 'fa-solid fa-circle-check mt-0.5 text-emerald-700';
                heading.textContent = 'Approved results Â· Analytics available';
                text.textContent = 'These analytics combine approved numeric results across your assigned subjects for this assessment.';
                displayStatus(icon, heading, text);
                refs.content.classList.remove('hidden');
            };
            const load = async (requestedYearId = '') => {
                try {
                    document.getElementById('page-error').classList.add('hidden');
                    refs.content.classList.add('hidden');
                    const request = url => fetch(url, {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' }
                    });
                    const identityResponse = await request('api.php?path=auth/me');
                    const yearsResponse = await request('api.php?path=teachers/years');
                    const identity = await identityResponse.json();
                    const yearsData = await yearsResponse.json();
                    if (!identityResponse.ok) throw new Error(identity.error || `Account data could not be loaded (${identityResponse.status}).`);
                    if (!yearsResponse.ok) throw new Error(yearsData.error || `Academic years could not be loaded (${yearsResponse.status}).`);
                    if (!Array.isArray(yearsData.academic_years)) throw new Error('The academic-year API returned invalid data.');
                    const selectedYearId = requestedYearId || yearsData.academic_years[0]?.id;
                    refs.yearSelect.replaceChildren(...yearsData.academic_years.map(year => option(String(year.id), year.name)));
                    if (selectedYearId) refs.yearSelect.value = String(selectedYearId);
                    if (!refs.yearSelect.value) throw new Error('No academic year is available for your teaching assignments.');
                    const yearQuery = `&academic_year_id=${encodeURIComponent(refs.yearSelect.value)}`;
                    const [assignmentsResponse, analyticsResponse] = await Promise.all([
                        request(`api.php?path=teachers/assignments${yearQuery}`),
                        request(`api.php?path=analytics${yearQuery}`)
                    ]);
                    const assignmentsData = await assignmentsResponse.json();
                    const analyticsData = await analyticsResponse.json();
                    if (!assignmentsResponse.ok) throw new Error(assignmentsData.error || `Teaching assignments could not be loaded (${assignmentsResponse.status}).`);
                    if (!analyticsResponse.ok) throw new Error(analyticsData.error || `Analytics could not be loaded (${analyticsResponse.status}).`);
                    const teacherId = String(identity.user?.id ?? '');
                    if (!teacherId || !Array.isArray(assignmentsData.assignments) ||
                        !Array.isArray(analyticsData.results) || !Array.isArray(analyticsData.grading_scale) ||
                        analyticsData.grading_scale.length === 0) {
                        throw new Error('The analytics APIs returned invalid data.');
                    }
                    const assignments = assignmentsData.assignments.map(item => ({
                        teacher_id: String(item.teacher_id),
                        class_id: String(item.class_id),
                        section: String(item.section_id),
                        section_name: item.section_name
                    }));
                    const classNames = new Map(assignmentsData.assignments.map(item => [String(item.class_id), item.class_name]));
                    setup = {
                        current_teacher_id: teacherId,
                        academic_year: assignmentsData.academic_year?.name || 'No active academic year',
                        grading_scale: analyticsData.grading_scale,
                        assignments,
                        classes: [...classNames].map(([id, name]) => ({ id, name }))
                    };
                    const resultSets = new Map();
                    analyticsData.results.forEach(row => {
                        const classId = String(row.class_id);
                        const sectionId = String(row.section_id);
                        const subjectId = String(row.subject_id);
                        const assessmentKey = String(row.assessment_key);
                        const setKey = [classId, sectionId, subjectId, assessmentKey].join('|');
                        if (!resultSets.has(setKey)) resultSets.set(setKey, {
                            class_id: classId,
                            section: sectionId,
                            subject_id: subjectId,
                            assessment_key: assessmentKey,
                            assessment_name: row.assessment_name,
                            subject_name: row.subject_name,
                            formative_max: Number(row.formative_maximum || 0),
                            summative_max: Number(row.summative_maximum || 0),
                            approved_by: row.approved_by,
                            approved_at: row.approved_at,
                            records: []
                        });
                        resultSets.get(setKey).records.push({
                            student_id: String(row.student_id),
                            formative: Number(row.formative_marks || 0),
                            summative: Number(row.summative_marks || 0),
                            effective_percentage: row.effective_percentage == null ? null : Number(row.effective_percentage),
                            eligible_maximum: row.eligible_maximum == null ? null : Number(row.eligible_maximum),
                            grade: row.grade,
                            full_name: row.full_name,
                            admission_number: row.admission_number
                        });
                    });
                    reportData = { result_sets: [...resultSets.values()] };
                    document.getElementById('year-badge').textContent = setup.academic_year;
                    if (!assignments.some(item => item.teacher_id === teacherId)) throw new Error('No teaching assignments are configured for you in this academic year.');
                    populateClasses();
                    refresh();
                } catch (error) {
                    showError(error.message || 'Analytics could not be loaded. Please try again.');
                }
            };
            refs.classSelect.addEventListener('change', () => { populateSections(); refresh(); });
            refs.sectionSelect.addEventListener('change', () => { populateAssessments(); refresh(); });
            refs.assessmentSelect.addEventListener('change', refresh);
            refs.yearSelect.addEventListener('change', () => load(refs.yearSelect.value));
            refs.search.addEventListener('input', renderRows);
            load();
        })();
    </script>
</body>
</html>
