<?php
declare(strict_types=1);

trait AccountsAutomation
{
    public function runAccountsAutomation(): array
    {
        $results = [];
        $record = $this->db->prepare('INSERT INTO accounts_automation_status(job,outcome,details) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE outcome=VALUES(outcome),details=VALUES(details),checked_at=CURRENT_TIMESTAMP');
        foreach (['payroll'=>$this->runPayrollSchedule(...)] as $job=>$run) {
            try {
                $result = $run();
                $outcome = isset($result['skipped']) ? 'skipped' : 'completed';
                $details = $result['skipped'] ?? sprintf('%s: draft prepared; %d active users have no salary set.', $result['period'],$result['missing_salaries']);
            } catch (Throwable $error) {
                error_log($error->__toString());
                $outcome = 'failed';
                $details = $error instanceof HttpError ? $error->getMessage() : 'Open the Accounts workflow to retry and review its settings.';
            }
            $record->execute([$job,$outcome,mb_substr($details,0,500)]);
            $results[$job] = ['outcome'=>$outcome, 'details'=>$details];
        }
        return $results;
    }

    private function accountsDashboard(string $method): void
    {
        Auth::requireRole('accounts');
        Http::requireMethod('GET');
        $month = date('Y-m-01');
        $admissions = $this->db->query('SELECT COUNT(CASE WHEN state IN ("requested","revision_requested") THEN 1 END) AS awaiting_issue,
            COUNT(CASE WHEN state="issued" THEN 1 END) AS outstanding,
            COUNT(CASE WHEN state="paid" THEN 1 END) AS paid FROM admission_fee_challans')->fetch();
        $payroll = $this->db->prepare('SELECT b.state,COUNT(e.id) AS employees,COUNT(e.paid_on) AS paid_count
            FROM payroll_batches b LEFT JOIN payroll_entries e ON e.batch_id=b.id WHERE b.period=? GROUP BY b.id,b.state');
        $payroll->execute([$month]);
        Http::json(['month'=>date('F Y'), 'admissions'=>$admissions,
            'payroll'=>$payroll->fetch() ?: null, 'automation'=>$this->db->query('SELECT * FROM accounts_automation_status ORDER BY job')->fetchAll(),
            'payroll_enabled'=>(bool)$this->payrollAutomationSettings()['auto_day']]);
    }
}
