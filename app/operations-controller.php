<?php
declare(strict_types=1);
require_once __DIR__ . '/operations-school.php';
require_once __DIR__ . '/operations-tools.php';

trait OperationsController
{
    use OperationsSchool, OperationsTools;
    private function operationsInstalled(): bool
    {
        return (bool)$this->db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='report_publications'")->fetchColumn();
    }

    private function operations(string $method, array $parts): void
    {
        $actor=Auth::requireRole('teacher','admin','super_admin');
        if (in_array($parts[1] ?? '', ['publications', 'calendar', 'readiness', 'jobs'], true)) {
            throw new HttpError(410, 'This School Operations feature was retired. Use Report Cards or System & Exam Settings.');
        }
        if (!$this->operationsInstalled()) throw new HttpError(503,'School Operations is being installed. Try again shortly.');
        $route=$parts[1]??'catalog';
        if ($route==='notices') $this->operationNotices($actor,$method,$parts);
        if ($route==='support') $this->operationSupport($actor,$method,$parts);
        Auth::requireRole('admin','super_admin');
        if ($route==='catalog' && $method==='GET') {
            $year=$this->operationYear($_GET,$actor);
            $q=$this->db->prepare('SELECT st.id,st.full_name,st.admission_number,e.section_id FROM students st JOIN student_enrollments e ON e.student_id=st.id WHERE e.academic_year_id=? ORDER BY st.full_name');$q->execute([$year]);$students=$q->fetchAll();
            $q=$this->db->prepare('SELECT so.id,so.section_id,so.subject_id,sub.name AS subject_name FROM subject_offerings so JOIN subjects sub ON sub.id=so.subject_id WHERE so.academic_year_id=? AND so.is_active=1 ORDER BY sub.name');$q->execute([$year]);$offerings=$q->fetchAll();
            Http::json(['years'=>$this->db->query('SELECT id,name,status FROM academic_years ORDER BY id DESC')->fetchAll(),
                'sections'=>$this->db->query('SELECT s.id,s.class_id,s.name,c.name AS class_name FROM sections s JOIN classes c ON c.id=s.class_id ORDER BY c.sort_order,c.name,s.name')->fetchAll(),
                'assessments'=>$this->db->query('SELECT a.id,a.stable_key,a.name,a.type,v.academic_year_id,v.class_id,v.version_number FROM assessments a JOIN exam_structure_versions v ON v.id=a.structure_version_id WHERE v.version_number=(SELECT MAX(x.version_number) FROM exam_structure_versions x WHERE x.academic_year_id=v.academic_year_id AND x.class_id=v.class_id) ORDER BY a.sort_order')->fetchAll(),
                'teachers'=>$this->db->query("SELECT id,display_name,username FROM users WHERE role='teacher' AND is_active=1 ORDER BY display_name,username,id")->fetchAll(),
                'students'=>$students,'offerings'=>$offerings,'active_year'=>$this->activeYear(),'selected_year'=>$year,'role'=>$actor['role']]);
        }
        if ($route==='history' && $method==='GET') Http::json(['results'=>$this->operationHistory($_GET),'grading_scale'=>$this->gradingScale()]);
        if ($route==='impact') $this->operationImpact($actor,$method);
        if ($route==='imports') $this->operationImports($actor,$method,$parts);
        if ($route==='health' && $method==='GET') { Auth::requireRole('super_admin'); Http::json($this->operationHealth()); }
        throw new HttpError(404,'Operations endpoint was not found.');
    }
}
