<section class="mb-5 overflow-hidden rounded-2xl border border-bmjs-border bg-white p-5 shadow-premium" aria-labelledby="checkpoint-heading">
    <h2 id="checkpoint-heading" class="font-heading text-lg font-bold">Performance over checkpoints</h2>
    <p id="checkpoint-person" class="mt-1 text-sm font-semibold text-bmjs-maroon"></p>
    <p class="mt-2 text-xs leading-relaxed text-bmjs-muted">All checkpoints in the selected year, class, section and person filters appear in exam order. The Assessment filter applies to the other statistics. First and latest averages can include different students or subjects; improvement compares only matching student/subject results within each class. Teacher comparisons also require the same teacher and section. pp means percentage points.</p>
    <p id="checkpoint-empty" class="mt-5 text-sm text-bmjs-muted">No approved numeric checkpoint results match this selection. Grade-only subjects and excluded assessments do not contribute numeric scores.</p>
    <div id="checkpoint-content" class="hidden">
        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border border-gray-200 p-4"><p class="text-xs text-bmjs-muted">First checkpoint average</p><p id="checkpoint-first" class="mt-2 text-2xl font-bold">-</p></article>
            <article class="rounded-xl border border-gray-200 p-4"><p class="text-xs text-bmjs-muted">Latest checkpoint average</p><p id="checkpoint-latest" class="mt-2 text-2xl font-bold">-</p></article>
            <article class="rounded-xl border border-gray-200 p-4"><p class="text-xs text-bmjs-muted">First to latest matched change</p><p id="checkpoint-change" class="mt-2 text-2xl font-bold">-</p></article>
            <article class="rounded-xl border border-gray-200 p-4"><p class="text-xs text-bmjs-muted">Matching result pairs</p><p id="checkpoint-pairs" class="mt-2 text-2xl font-bold">0</p></article>
        </div>
        <div id="checkpoint-chart" class="mt-4"></div>
        <p class="my-3 text-xs text-bmjs-muted">Each point shows the average of approved subject percentages, using each student's eligible marks. Missing checkpoints are omitted. At least two checkpoints with matching results are needed to measure change. With multiple classes, first/latest statistics use each class's own first/latest available checkpoint.</p>
        <div class="overflow-x-auto"><table class="w-full min-w-[820px] text-left text-sm">
            <caption class="sr-only">Checkpoint averages, pass rates and matched changes from the previous available checkpoint within each class</caption>
            <thead class="text-xs uppercase tracking-wider text-bmjs-muted"><tr class="border-b border-gray-100"><th class="px-5 py-4">Class</th><th class="px-5 py-4">Checkpoint</th><th class="px-5 py-4 text-center">Results</th><th class="px-5 py-4 text-center">Average</th><th class="px-5 py-4 text-center">Pass rate</th><th class="px-5 py-4 text-center">Change vs previous</th><th class="px-5 py-4 text-center">Matched pairs</th></tr></thead>
            <tbody id="checkpoint-rows" class="divide-y divide-gray-100"></tbody>
        </table></div>
    </div>
</section>
