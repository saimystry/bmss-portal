<?php
declare(strict_types=1);

trait FeeExports
{
    private function exportAdmissionFeeChallansCsv(): void
    {
        $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $query = $this->admissionFeeQuery();
        $rows = (function () use ($query): Generator {
            while ($row = $query->fetch()) {
                $fee = $this->feePresentation($row);
                yield [$fee['challan_number'], $fee['full_name'], $fee['admission_number'] ?: $fee['application_number'],
                    $fee['class_name'], $fee['section_name'], $fee['father_name'],
                    self::csvMoney($fee['total_minor']), self::csvMoney($fee['paid_minor']), self::csvMoney($fee['balance_minor']),
                    $fee['payment_status'], $fee['due_on'], $fee['requested_at'], $fee['issued_at']];
            }
        })();
        Http::csv('admission-challans-' . date('Y-m-d') . '.csv',
            ['challan_number','student_name','admission_number','class','section','father_name','total_amount','paid_amount','balance','status','due_date','requested_date','issued_date'], $rows);
    }

    private static function csvMoney(mixed $minor): string
    {
        return number_format((int)$minor / 100, 2, '.', '');
    }
}
