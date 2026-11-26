<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page-guard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benchmark School System, Westridge Campus | Report Card Template</title>
    <link rel="stylesheet" href="assets/css/app.css?v=bmss-westridge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>:root{--sidebar-width-expanded:280px;--sidebar-width-collapsed:88px;--sidebar-transition:.4s cubic-bezier(.2,.8,.2,1)}body{background:#f6f5fa;color:#28223a}.main-wrapper{margin-left:var(--sidebar-width-expanded);transition:margin-left var(--sidebar-transition);min-height:100vh;display:flex;flex-direction:column}body.sidebar-collapsed .main-wrapper{margin-left:var(--sidebar-width-collapsed)}@media(max-width:767px){.main-wrapper,body.sidebar-collapsed .main-wrapper{margin-left:0}}</style>
<link rel="stylesheet" href="assets/css/responsive.css?v=bmss-westridge">
</head>
<body class="antialiased" data-portal-role="admin">
    <div id="sidebar-component"></div>
    <div class="main-wrapper">
        <header class="sticky top-0 z-40 flex h-20 items-center justify-between border-b border-gray-200/60 bg-bmjs-bg/90 px-6 backdrop-blur-md lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-bmjs-muted">Super Admin workspace</p><p class="font-semibold">Report Card Template</p></div><a href="admin-report-cards.php" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-semibold">View finalized reports</a></header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-5 lg:p-8">
            <section class="mb-6"><h1 class="font-heading text-3xl font-bold">Report Card Template</h1><p class="mt-1 max-w-3xl text-sm text-bmjs-muted">Customize the HTML used for each student's combined checkpoint or term report. Admins can view reports only after all assigned subject results for the class and section are approved.</p></section>
            <div id="page-error" class="mb-5 hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"></div>
            <div id="notice" class="mb-5 hidden rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800" role="status"></div>
            <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(360px,0.9fr)]">
                <section class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                    <label for="template-type" class="text-sm font-bold">Template option
                        <select id="template-type" class="ml-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-normal">
                            <option value="standard">Standard report template</option>
                            <option value="comments">Teacher comments template</option>
                        </select>
                    </label>
                    <p id="template-copy-note" class="mt-2 hidden rounded-lg border border-blue-100 bg-blue-50 p-3 text-xs text-blue-900">This is a separate copy of the standard template. Saving changes here will not modify the standard report template.</p>
                    <label for="template-code" class="mt-4 block text-sm font-bold">Report HTML</label>
                    <textarea id="template-code" rows="25" spellcheck="false" class="mt-2 w-full rounded-xl border border-gray-200 bg-slate-950 p-4 font-mono text-xs leading-5 text-emerald-100 outline-none focus:border-bmjs-maroon"></textarea>
                    <div class="mt-4 flex flex-wrap gap-2"><button id="preview-template" type="button" class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-semibold">Preview sample</button><button id="save-template" type="button" class="rounded-xl bg-bmjs-maroon px-4 py-2.5 text-sm font-bold text-white">Save template</button><button id="reset-template" type="button" class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-semibold">Restore starter template</button></div>
                </section>
                <div>
                    <section class="rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium">
                        <h2 class="font-heading text-lg font-bold">Available placeholders</h2>
                        <p class="mt-1 text-sm text-bmjs-muted">Use these exact tokens. Values are inserted as text; the subject table is rendered as escaped result rows.</p>
                        <div class="mt-4 grid gap-2 text-xs sm:grid-cols-2">
                            <code>{{student.name}}</code><code>{{student.admission_number}}</code>
                            <code>{{class.name}}</code><code>{{section}}</code>
                            <code>{{academic_year}}</code><code>{{assessment.name}}</code>
                            <code>{{assessment.term}}</code><code>{{approved_at}}</code>
                            <code>{{class_teacher.name}}</code><code>{{deputy_directress.name}}</code>
                            <code>{{attendance.total_days}}</code><code>{{attendance.days_attended}}</code>
                            <code>{{attendance.days_absent}}</code><code>{{subject_results_table}}</code>
                            <code>{{grading_scale_table}}</code>
                        </div>
                        <p class="mt-4 rounded-xl border border-amber-100 bg-amber-50 p-3 text-xs leading-5 text-amber-900">For safety, report HTML is shown in a sandbox without script execution, forms, or access to the portal. Keep styling inline in a &lt;style&gt; block; remote resources are blocked. The local school header and watermark images are allowed.</p>
                    </section>
                    <section class="mt-5 overflow-hidden rounded-2xl border border-bmjs-border bg-white shadow-premium">
                        <div class="border-b border-gray-100 px-4 py-3"><h2 class="font-heading font-bold">Sample preview</h2></div>
                        <p class="bmjs-preview-hint">The preview keeps its print layout. Swipe sideways to see the full report.</p>
                        <iframe id="template-preview" title="Report card template sample preview" sandbox="allow-same-origin" class="h-[620px] w-full bg-white"></iframe>
                    </section>
                </div>
            </div>
        </main>
        <div id="footer-component"></div>
    </div>
    <script src="components/components-loader.js?v=<?= filemtime(__DIR__ . "/components/components-loader.js") ?>"></script>
    <script>
        (() => {
            const templateKey = 'bmjs_report_card_template_v1';
            const auditKey = 'bmjs_superadmin_audit_v1';
            const accountKey = 'bmjs_superadmin_accounts_v1';
            const activeKey = 'bmjs_current_admin_id_v1';
            let canManageTemplate = false;
            let currentAdmin;
            const starter = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{assessment.name}} Evaluation Report - {{student.name}}</title>
<style>
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #e9e9e9; }
body { font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif; color: #000; line-height: 1.22; }
.page { position: relative; width: 794px; min-height: 1123px; margin: 0 auto; background: #fff; overflow: hidden; }
.frame { position: absolute; inset: 32px; border: 1px solid #000; pointer-events: none; }
.wm { position: absolute; left: 185px; top: 305px; width: 422px; height: 511px; opacity: .1; }
.banner { position: absolute; left: 51px; top: 45px; width: 692px; height: 98px; object-fit: contain; }
.banner { display: flex; align-items: center; justify-content: center; gap: 22px; color: #49346b; text-align: center; font-size: 21px; }
.banner img { width: 78px; height: 92px; object-fit: contain; }
.banner strong { font-size: 30px; }
.banner em { color: #9e4e16; font-size: 16px; }
.wm { object-fit: contain; }
h1, h2 { position: absolute; left: 0; width: 794px; margin: 0; text-align: center; font-size: 24px; font-weight: 700; line-height: 29px; }
h1 { top: 149px; } h2 { top: 189px; padding-left: 18px; }
h1 span, h2 span { text-decoration: underline; text-decoration-thickness: 1.6px; text-underline-offset: 2px; }
.info { position: absolute; left: 114px; top: 243px; font-size: 18.67px; font-weight: 700; }
.info div { min-height: 33px; display: flex; }
.info b { display: block; width: 211px; flex: 0 0 211px; }
.info i { font-style: normal; }
.content { position: absolute; left: 80px; top: 351px; width: 634px; }
.results table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.results th, .results td { border: 1px solid #000; padding: 5px 4px; text-align: center; vertical-align: middle; font-size: 14px; overflow-wrap: anywhere; }
.results th { background: #e7e6e6; font-size: 15px; font-weight: 700; line-height: 1.2; height: 48px; }
.results td { text-align: center; vertical-align: middle; }
.results td:first-child { text-align: center; padding-left: 4px; font-size: 15px; font-weight: 700; }
.results tr.grand td, .results tfoot td, .results tfoot th { background: #f2f2f2; font-weight: 700; }
.lower { display: flex; justify-content: space-between; height: 140px; margin-top: 19px; }
.lower table { border-collapse: collapse; table-layout: fixed; }
.lower .grading { width: 250px; } .lower .attend { width: 270px; }
.lower td, .lower th { border: 1px solid #000; padding: 2px 5px; font-size: 14px; height: 20px; }
.lower th { background: #e7e6e6; font-size: 15px; font-weight: 700; height: 24px; text-align: center; }
.grading td:first-child, .attend td:first-child { text-align: left; }
.grading td:last-child, .attend td:last-child { text-align: center; font-weight: 700; }
.sig { position: absolute; bottom: 80px; width: 180px; text-align: center; }
.sig .name { font-family: Mistral, "Segoe Script", "Lucida Handwriting", "Brush Script MT", cursive; font-size: 20px; line-height: 27px; min-height: 29px; overflow-wrap: anywhere; }
.sig .line { border-top: 1px solid #000; padding-top: 4px; font-size: 14px; font-weight: 700; }
.sig.s1 { left: 96px; } .sig.s2 { left: 304px; }
.date { position: absolute; right: 70px; bottom: 63px; font-size: 14px; font-weight: 700; white-space: nowrap; }
@media print { html, body { background: #fff; } .page { margin: 0; } }
</style>
</head>
<body>
<div class="page">
    <div class="frame"></div>
    <img class="wm" src="img/logo.png?v=bmss-westridge" alt="">
    <div class="banner"><img src="img/logo.png?v=bmss-westridge" alt=""><div><strong>Benchmark School System</strong><br>Westridge Campus<br><em>Realising Your Dreams</em></div></div>
    <h1><span>{{assessment.name}} EVALUATION REPORT</span></h1>
    <h2><span>ACADEMIC SESSION {{academic_year}} ({{assessment.term}})</span></h2>
    <div class="info">
        <div><b>NAME:</b><i>{{student.name}}</i></div>
        <div><b>GRADE/SECTION:</b><i>{{class.name}} {{section}}</i></div>
        <div><b>ADMISSION #</b><i>{{student.admission_number}}</i></div>
    </div>
    <div class="content">
        <div class="results">{{subject_results_table}}</div>
        <div class="lower">
            {{grading_scale_table}}
            <table class="attend"><colgroup><col style="width:78%"><col style="width:22%"></colgroup><tr><th colspan="2">Attendance</th></tr><tr><td>Total Days</td><td>{{attendance.total_days}}</td></tr><tr><td>Days Attended</td><td>{{attendance.days_attended}}</td></tr><tr><td>Absent</td><td>{{attendance.days_absent}}</td></tr></table>
        </div>
    </div>
    <div class="sig s1"><div class="name">{{class_teacher.name}}</div><div class="line">CLASS TEACHER</div></div>
    <div class="sig s2"><div class="name">{{deputy_directress.name}}</div><div class="line">DEPUTY DIRECTRESS</div></div>
    <div class="date">Date: {{approved_at}}</div>
</div>
</body>
</html>`;
            const $ = id => document.getElementById(id);
            const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            })[char]);
            const showError = text => {
                $('notice').classList.add('hidden');
                $('page-error').textContent = text;
                $('page-error').classList.remove('hidden');
            };
            const showSuccess = text => {
                $('page-error').classList.add('hidden');
                $('notice').textContent = text;
                $('notice').classList.remove('hidden');
            };
            const api = async (method = 'GET', body = null, type = $('template-type').value) => {
                const headers = { Accept: 'application/json' };
                if (body !== null) {
                    const csrfResponse = await fetch('api.php?path=auth/csrf', {
                        credentials: 'same-origin',
                        headers
                    });
                    const csrf = await csrfResponse.json();
                    if (!csrfResponse.ok) throw new Error(csrf.error || 'Unable to start a secure request.');
                    headers['Content-Type'] = 'application/json';
                    headers['X-CSRF-Token'] = csrf.csrf_token;
                }
                const response = await fetch(`api.php?path=report-template&template_type=${encodeURIComponent(type)}`, {
                    method,
                    credentials: 'same-origin',
                    headers,
                    ...(body === null ? {} : { body: JSON.stringify({ ...body, template_type: type }) })
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || `Request failed (${response.status}).`);
                return data;
            };
            const securedDocument = html => {
                const policy = '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src \'self\' data:; font-src \'none\'; object-src \'none\'; base-uri \'none\'; form-action \'none\';">';
                const documentHtml = /<html[\s>]/i.test(html)
                    ? html
                    : `<!doctype html><html><head><meta charset="utf-8"></head><body>${html}</body></html>`;
                if (/<head[\s>]/i.test(documentHtml)) return documentHtml.replace(/<head([^>]*)>/i, `<head$1>${policy}`);
                return documentHtml.replace(/<html([^>]*)>/i, `<html$1><head>${policy}</head>`);
            };
            const sampleTable = '<table style="width:100%;table-layout:fixed;border-collapse:collapse;text-align:center;vertical-align:middle"><colgroup><col style="width:44%"><col style="width:15%"><col style="width:18%"><col style="width:11%"><col style="width:12%"></colgroup><thead><tr><th style="border:1px solid #000;padding:6px;background:#e7e6e6">Subject</th><th style="border:1px solid #000;padding:6px;background:#e7e6e6">Total Marks</th><th style="border:1px solid #000;padding:6px;background:#e7e6e6">Obtained Marks</th><th style="border:1px solid #000;padding:6px;background:#e7e6e6">%</th><th style="border:1px solid #000;padding:6px;background:#e7e6e6">Grade</th></tr></thead><tbody><tr><td style="border:1px solid #000;padding:6px">Mathematics</td><td style="border:1px solid #000;padding:6px">100</td><td style="border:1px solid #000;padding:6px">90</td><td style="border:1px solid #000;padding:6px">90%</td><td style="border:1px solid #000;padding:6px">A*</td></tr><tr><td style="border:1px solid #000;padding:6px">Science</td><td style="border:1px solid #000;padding:6px">100</td><td style="border:1px solid #000;padding:6px">85</td><td style="border:1px solid #000;padding:6px">85%</td><td style="border:1px solid #000;padding:6px">A</td></tr></tbody><tfoot><tr><th style="border:1px solid #000;padding:6px;background:#f2f2f2">Overall</th><td style="border:1px solid #000;padding:6px;background:#f2f2f2">200</td><td style="border:1px solid #000;padding:6px;background:#f2f2f2">175</td><td style="border:1px solid #000;padding:6px;background:#f2f2f2">88%</td><td style="border:1px solid #000;padding:6px;background:#f2f2f2">A*</td></tr></tfoot></table>';
            let gradingScale = [];
            const sampleGrade = percentage => gradingScale.find(band => percentage >= Number(band.minimum_percentage))?.grade_label || '-';
            const gradingScaleTable = () => {
                const rows = gradingScale.map((band, index) => {
                    const minimum = Number(band.minimum_percentage);
                    const range = index === 0 ? `${minimum}% - 100%` : `${minimum}% to below ${Number(gradingScale[index - 1].minimum_percentage)}%`;
                    return `<tr><td>${escapeHtml(range)}</td><td>${escapeHtml(band.grade_label)}</td></tr>`;
                }).join('');
                return `<table class="grading"><colgroup><col style="width:78%"><col style="width:22%"></colgroup><tr><th colspan="2">Grading Scale</th></tr>${rows}</table>`;
            };
            const renderPreview = () => {
                const values = {
                    'student.name': 'Amina Noor',
                    'student.admission_number': 'BmSS-JS-26-0305',
                    'class.name': 'Grade 3',
                    section: 'Mars',
                    academic_year: '2026-2027',
                    'assessment.name': 'Mid-Term Examination',
                    'assessment.term': 'Mid-Term 2026',
                    'class_teacher.name': 'Class Teacher Name',
                    'deputy_directress.name': '',
                    approved_at: new Date().toLocaleDateString(),
                    'attendance.total_days': '50',
                    'attendance.days_attended': '48',
                    'attendance.days_absent': '2'
                };
                let gradeIndex = 0;
                const accurateSample = sampleTable.replace(/(<td[^>]*>)(A\*|A)(<\/td>)/g, (_, open, grade, close) =>
                    open + escapeHtml(sampleGrade([90, 85, 88][gradeIndex++])) + close
                );
                const previewTable = $('template-type').value === 'comments'
                    ? accurateSample.replace('</tbody>', '<tr><td style="border:1px solid #000;padding:5px;font-size:12px;text-align:left">Teacher Comment</td><td colspan="4" style="border:1px solid #000;padding:5px;font-size:12px;text-align:left">Shows the teacher comment for this subject.</td></tr></tbody>')
                    : accurateSample;
                const rendered = $('template-code').value.replace(/{{\s*([a-zA-Z0-9_.]+)\s*}}/g, (token, name) =>
                    name === 'subject_results_table' ? previewTable : name === 'grading_scale_table' ? gradingScaleTable() : escapeHtml(values[name] ?? token)
                );
                $('template-preview').srcdoc = securedDocument(rendered);
            };
            let standardTemplateHtml = starter;
            let templateRequest = 0;
            let loadedTemplateType = null;
            const loadTemplate = async (type, initial = false) => {
                const requestId = ++templateRequest;
                loadedTemplateType = null;
                $('save-template').disabled = true;
                try {
                    const data = await api('GET', null, type);
                    if (requestId !== templateRequest || type !== $('template-type').value) return;
                    loadedTemplateType = type;
                    $('save-template').disabled = false;
                    const html = data.template?.html_content || (type === 'comments' ? standardTemplateHtml : starter);
                    if (type === 'standard') standardTemplateHtml = html;
                    $('template-code').value = html;
                    $('template-copy-note').classList.toggle('hidden', type !== 'comments');
                    $('reset-template').textContent = type === 'comments' ? 'Copy standard template' : 'Restore starter template';
                    renderPreview();
                } catch (error) {
                    if (requestId !== templateRequest) return;
                    showError(error.message || 'The report template could not be loaded.');
                    if (initial) ['template-code','template-type','preview-template','save-template','reset-template'].forEach(id => { $(id).disabled = true; });
                }
            };
            const init = async () => {
                try {
                    const response = await fetch('api.php?path=school/grading-scale', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                    const data = await response.json();
                    if (!response.ok || !Array.isArray(data.grading_scale)) throw new Error(data.error || 'The grading scale could not be loaded.');
                    gradingScale = [...data.grading_scale].sort((a, b) => Number(b.minimum_percentage) - Number(a.minimum_percentage));
                } catch (error) {
                    showError(error.message);
                    return;
                }
                await loadTemplate('standard', true);
            };
            $('template-type').addEventListener('change', () => loadTemplate($('template-type').value));
            $('preview-template').addEventListener('click', renderPreview);
            let previewTimer;
            $('template-code').addEventListener('input', () => {
                clearTimeout(previewTimer);
                previewTimer = setTimeout(renderPreview, 250);
            });
            $('save-template').addEventListener('click', async () => {
                const button = $('save-template');
                button.disabled = true;
                $('template-type').disabled = true;
                try {
                    const type = $('template-type').value;
                    if (loadedTemplateType !== type) throw new Error('Wait for the selected template to finish loading before saving.');
                    const template = $('template-code').value;
                    if (!template.trim()) throw new Error('Enter the report card HTML before saving.');
                    if (new TextEncoder().encode(template).length > 100000) throw new Error('The report template must be 100,000 bytes or fewer.');
                    if (!/{{\s*subject_results_table\s*}}/.test(template)) throw new Error('Include {{subject_results_table}} so approved subject results appear on every report.');
                    await api('PUT', { html_content: template }, type);
                    if (type === 'standard') standardTemplateHtml = template;
                    showSuccess(`${type === 'comments' ? 'Teacher comments' : 'Standard'} report card template saved.`);
                    renderPreview();
                } catch (error) {
                    showError(error.message || 'The report template could not be saved.');
                } finally {
                    $('template-type').disabled = false;
                    button.disabled = loadedTemplateType !== $('template-type').value;
                }
            });
            $('reset-template').addEventListener('click', () => {
                $('template-code').value = $('template-type').value === 'comments' ? standardTemplateHtml : starter;
                renderPreview();
            });
            init();
        })();
    </script>
</body>
</html>
