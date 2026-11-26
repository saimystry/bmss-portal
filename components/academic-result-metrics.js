(() => {
    const asNumber = value => Number.isFinite(Number(value)) ? Number(value) : 0;
    const numericOutcome = (row, scale) => {
        const formativeMaximum = asNumber(row.formative_maximum);
        const summativeMaximum = asNumber(row.summative_maximum);
        const maximum = row.eligible_maximum != null ? asNumber(row.eligible_maximum) : formativeMaximum + summativeMaximum;
        const hasRawMarks = (row.formative_marks != null && row.formative_marks !== "") ||
            (row.summative_marks != null && row.summative_marks !== "");
        const hasMarks = hasRawMarks || (row.effective_percentage != null && row.effective_percentage !== "");
        if (!hasMarks || maximum <= 0 || ["new_student", "exempt"].includes(row.exam_attendance)) return null;
        const formative = asNumber(row.formative_marks);
        const summative = asNumber(row.summative_marks);
        const rawPercentage = row.effective_percentage == null || row.effective_percentage === ""
            ? (formative + summative) / maximum * 100
            : Number(row.effective_percentage);
        if (!Number.isFinite(rawPercentage)) return null;
        const percentage = Math.max(0, Math.min(100, rawPercentage));
        const band = scale.find(item => percentage >= asNumber(item.minimum_percentage));
        const grade = String(row.grade || band?.grade_label || "Ungraded");
        const matchingBand = scale.find(item =>
            String(item.grade_label).trim().toLocaleLowerCase() === grade.trim().toLocaleLowerCase()
        );
        const passing = asNumber(matchingBand ? matchingBand.is_passing : band?.is_passing) === 1;
        const score = row.assessment_mode === "overall_blend" || !hasRawMarks
            ? percentage / 100 * maximum
            : formative + summative;
        return { ...row, percentage, grade, passing, maximum, score };
    };
    window.BmssAcademicResults = { numericOutcome };
})();
