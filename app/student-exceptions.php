<?php
declare(strict_types=1);

final class StudentExceptions
{
    private array $years = [];
    private array $casesByStudent = [];
    private array $offerings = [];
    private array $assessments = [];
    public function __construct(private PDO $db) {}
    public function clear(): void { $this->years = []; $this->casesByStudent = []; $this->offerings = []; $this->assessments = []; }
    public function offering(int $id): array
    {
        if (!isset($this->offerings[$id])) {
            $q=$this->db->prepare('SELECT so.*,sec.class_id FROM subject_offerings so JOIN sections sec ON sec.id=so.section_id WHERE so.id=?');
            $q->execute([$id]); $this->offerings[$id]=$q->fetch() ?: [];
        }
        return $this->offerings[$id];
    }
    public function assessment(int $id): array
    {
        if (!isset($this->assessments[$id])) {
            $q=$this->db->prepare('SELECT a.*,v.class_id,v.academic_year_id FROM assessments a JOIN exam_structure_versions v ON v.id=a.structure_version_id WHERE a.id=?');
            $q->execute([$id]); $this->assessments[$id]=$q->fetch() ?: [];
        }
        return $this->assessments[$id];
    }
    public function cases(int $year): array
    {
        if (!isset($this->years[$year])) {
            $q=$this->db->prepare('SELECT * FROM student_exception_cases WHERE academic_year_id=? AND revoked_at IS NULL ORDER BY case_type DESC,id');
            $q->execute([$year]); $this->years[$year]=$q->fetchAll();
        }
        return $this->years[$year];
    }
    private function studentCases(int $year, int $student): array
    {
        if (!isset($this->casesByStudent[$year])) {
            $this->casesByStudent[$year] = [];
            foreach ($this->cases($year) as $case) {
                $this->casesByStudent[$year][(int)$case['student_id']][] = $case;
            }
        }
        return $this->casesByStudent[$year][$student] ?? [];
    }

    public function find(int $student, int $offering, int $assessment): ?array
    {
        $o=$this->offering($offering); $a=$this->assessment($assessment);
        if (!$o || !$a) return null;
        foreach ($this->studentCases((int)$o['academic_year_id'], $student) as $case) {
            if ($case['case_type']==='attendance_adjustment') continue;
            if ($case['subject_id']!==null && (int)$case['subject_id']!==(int)$o['subject_id']) continue;
            if ($case['assessment_key']!==null && ($case['assessment_key']!==$a['stable_key'] || (int)$case['class_id']!==(int)$a['class_id'])) continue;
            return $case;
        }
        return null;
    }
    public function attendanceDays(int $student,int $section,int $assessment,int $year): ?int
    {
        $a=$this->assessment($assessment);
        if (!$a || (int)$a['academic_year_id']!==$year) return null;
        foreach ($this->studentCases($year, $student) as $case) {
            if ($case['case_type']==='attendance_adjustment'
                && (int)$case['section_id']===$section && (int)$case['class_id']===(int)$a['class_id']
                && $case['assessment_key']===$a['stable_key']) return (int)$case['eligible_days'];
        }
        return null;
    }
    public function rows(array $rows): array
    {
        foreach ($rows as &$row) {
            if (empty($row['student_id']) || empty($row['offering_id']) || empty($row['assessment_id'])) continue;
            $case=$this->find((int)$row['student_id'],(int)$row['offering_id'],(int)$row['assessment_id']);
            if (!$case) {
                if (($row['exam_attendance']??'')==='exempt' && ($this->assessment((int)$row['assessment_id'])['mode']??'')!=='calculated') {
                    $row['exam_attendance']='present';
                    $row['exception_label']='Exception revoked — marks required';
                }
                continue;
            }
            $row['exam_attendance']='exempt';
            foreach (['formative_marks','summative_marks','effective_percentage','grade','award_note'] as $field) if (array_key_exists($field,$row)) $row[$field]=null;
            $row['eligible_maximum']=0;
            $row['exception_case_id']=(int)$case['id'];
            $row['exception_type']=$case['case_type'];
            $row['exception_label']=$case['case_type']==='subject_exemption'?'Subject exempt':'Assessment excluded';
        }
        unset($row);
        return $rows;
    }
}
