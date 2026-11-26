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

    private function monthlyRegisterRows(bool $unbuffered = false): Generator
    {
        $period = $this->voucherPeriod($_GET['month'] ?? date('Y-m'));
        $status = $_GET['status'] ?? '';
        if (!is_string($status) || !in_array($status, ['', 'Issued', 'Partially paid', 'Paid', 'Overdue'], true)) {
            throw new HttpError(422, 'Choose a valid voucher status.');
        }
        $term = mb_strtolower($this->nullableString($_GET['q'] ?? null, 100) ?? '');
        $permissions = $this->voucherChargeSettings($period);
        if ($unbuffered) $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $query = $this->db->prepare('SELECT * FROM monthly_fee_vouchers WHERE period=? ORDER BY class_name,section_name,student_name,id');
        $query->execute([$period]);
        while ($row = $query->fetch()) {
            $voucher = $this->monthlyPresentation($row, $permissions);
            if ($status !== '' && ($status === 'Overdue' ? !$voucher['overdue'] : $status !== $voucher['status'])) continue;
            $search = mb_strtolower(implode(' ', [$voucher['student_name'],$voucher['admission_number'],$voucher['class_name'],$voucher['voucher_number']]));
            if ($term !== '' && !str_contains($search, $term)) continue;
            yield $voucher;
        }
    }

    private function exportMonthlyVouchersCsv(): void
    {
        $rows = (function (): Generator {
            foreach ($this->monthlyRegisterRows(true) as $voucher) {
                yield [$voucher['voucher_number'],$voucher['student_name'],$voucher['admission_number'],$voucher['class_name'],$voucher['section_name'],
                    substr($voucher['period'],0,7),
                    ...array_map(self::csvMoney(...), array_map(fn($key) => $voucher[$key . '_minor'], [...self::MONTHLY_CHARGES,'fine'])),
                    self::csvMoney($voucher['total_minor']),self::csvMoney($voucher['paid_minor']),self::csvMoney($voucher['balance_minor']),
                    $voucher['status'],$voucher['due_on'],$voucher['issued_on']];
            }
        })();
        Http::csv('monthly-vouchers.csv', ['voucher_number','student_name','admission_number','class','section','period',
            'tuition','annual','ict','lms','arrears','adjustment','fine','total','paid','balance','status','due_date','issued_date'], $rows);
    }

    private static function csvMoney(mixed $minor): string
    {
        return number_format((int)$minor / 100, 2, '.', '');
    }
}
