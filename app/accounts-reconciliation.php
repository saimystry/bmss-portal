<?php
declare(strict_types=1);

trait AccountsReconciliation
{
    private function bankReferenceKey(string $reference): string
    {
        return hash('sha256', mb_strtolower(preg_replace('/\s+/u', ' ', trim($reference))));
    }

    private function bankReferenceExists(string $reference): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM one_bill_payment_references WHERE reference_key=?
            UNION ALL SELECT 1 FROM monthly_fee_payments WHERE method="one_bill" AND reference=?
            UNION ALL SELECT 1 FROM admission_fee_payments WHERE method="one_bill" AND payment_reference=? LIMIT 1');
        $query->execute([$this->bankReferenceKey($reference),$reference,$reference]);
        return (bool)$query->fetchColumn();
    }

    private function claimOneBillPayment(array $actor, string $type, int $id, string $reference): void
    {
        if ($this->bankReferenceExists($reference)) throw new HttpError(409, 'This 1Bill reference has already been recorded.');
        $this->db->prepare('INSERT INTO one_bill_payment_references(reference_key,reference,voucher_type,voucher_id,verified_by) VALUES (?,?,?,?,?)')
            ->execute([$this->bankReferenceKey($reference),$reference,$type,$id,$actor['id']]);
    }

    private function receiptEvidence(array $body): array
    {
        $encoded = $body['evidence'] ?? null;
        if ($encoded === null || $encoded === '') return [null,null];
        if (!is_string($encoded) || strlen($encoded) > 4 * 1024 * 1024) {
            throw new HttpError(422, 'Choose a PDF, JPEG or PNG receipt up to 3 MB.');
        }
        $bytes = base64_decode($encoded, true);
        $mime = $bytes === false || $bytes === '' ? false : (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!in_array($mime, ['application/pdf','image/jpeg','image/png'], true)) {
            throw new HttpError(422, 'Choose a valid PDF, JPEG or PNG receipt.');
        }
        return [$mime,$bytes];
    }

    private function downloadReceipt(string $type, int $voucher, int $payment): never
    {
        Auth::requireRole('accounts');
        $query = $this->db->prepare($type === 'monthly'
            ? 'SELECT evidence_mime,evidence_blob FROM monthly_fee_payments WHERE voucher_id=? AND id=?'
            : 'SELECT evidence_mime,evidence_blob FROM admission_fee_payments WHERE challan_id=? AND id=?');
        $query->execute([$voucher,$payment]);
        $row = $query->fetch();
        $extension = ['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$row['evidence_mime'] ?? ''] ?? null;
        if (!$extension || $row['evidence_blob'] === null) throw new HttpError(404, 'There is no receipt attached to that payment.');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="receipt-' . $payment . '.' . $extension . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo $row['evidence_blob'];
        exit;
    }

    private function accountsReconciliation(string $method, array $parts): void
    {
        $actor = Auth::requireRole('accounts');
        Http::requireMethod('POST');
        $action = $parts[1] ?? '';
        if (!in_array($action, ['preview','confirm'], true)) throw new HttpError(404, 'Reconciliation action was not found.');
        $body = Http::body();
        $rows = $this->statementRows($body['csv'] ?? null);
        $review = $this->reviewStatementRows($rows);
        if ($action === 'preview') Http::json(['rows'=>$review]);

        $selection = $body['selected'] ?? null;
        if (!is_array($selection) || !$selection || count($selection) > count($rows)) throw new HttpError(422, 'Select the matched payments to verify.');
        $reviewByLine = array_column($review, null, 'line');
        $recorded = [];
        $skipped = [];
        foreach ($selection as $match) {
            $line = is_array($match) ? filter_var($match['line'] ?? null, FILTER_VALIDATE_INT) : false;
            $row = $line === false ? null : ($reviewByLine[$line] ?? null);
            if (!$row || $row['status'] !== 'matched' || $row['type'] !== ($match['type'] ?? null) || (int)$row['id'] !== (int)($match['id'] ?? 0)) {
                $skipped[] = ['line'=>$line, 'message'=>($row && $row['status'] !== 'matched') ? $row['message'] : 'The selected match changed. Preview the statement again.'];
                continue;
            }
            unset($reviewByLine[$line]);
            $this->db->beginTransaction();
            try {
                $type = $row['type'];
                $id = (int)$row['id'];
                $voucher = $type === 'monthly' ? $this->monthlyVoucher($id, true) : $this->lockStatementChallan($id);
                $this->assertStatementVoucher($row, $voucher);
                $payment = [
                    'amount'=>number_format($row['amount_minor'] / 100, 2, '.', ''),
                    'reference'=>$row['reference'],'method'=>'one_bill','paid_on'=>$row['paid_on'],
                ];
                if ($type === 'monthly') $this->recordMonthlyPayment($actor, $voucher, $payment);
                else $this->verifyAdmissionPayment($actor, $voucher, $payment);
                $this->writeAudit($actor, $type === 'monthly' ? 'monthly_voucher_payment' : 'admission_fee_payment',
                    $type === 'monthly' ? 'monthly_fee_voucher' : 'admission_fee_challan', (string)$id, ['source'=>'1Bill statement']);
                $this->db->commit();
                $recorded[] = $line;
            } catch (Throwable $error) {
                $this->db->rollBack();
                if (!$error instanceof HttpError && !($error instanceof PDOException && $error->getCode() === '23000')) throw $error;
                $skipped[] = ['line'=>$line, 'message'=>$error instanceof HttpError ? $error->getMessage() : 'A duplicate payment was detected.'];
            }
        }
        Http::json(['recorded'=>$recorded,'skipped'=>$skipped]);
    }

    private function lockStatementChallan(int $id): array
    {
        $query = $this->db->prepare('SELECT * FROM admission_fee_challans WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        $row = $query->fetch();
        if (!$row) throw new HttpError(404, 'The admission challan was removed.');
        return $row;
    }

    private function assertStatementVoucher(array $row, array $voucher): void
    {
        if ($row['bill_number'] !== null && strcasecmp($row['bill_number'], $voucher['bill_number'] ?? '') !== 0) {
            throw new HttpError(409, 'The 1Bill invoice number changed. Preview the statement again.');
        }
        if ($row['type'] === 'admission' && $voucher['state'] !== 'issued') throw new HttpError(409, 'The admission challan is unavailable for payment.');
        $balance = (int)$voucher['total_minor'] - (int)$voucher['paid_minor'];
        if ($balance <= 0) throw new HttpError(409, 'This voucher has no outstanding balance.');
        if ($row['type'] === 'monthly' && $row['paid_on'] > $voucher['due_on'] && !(int)$voucher['fine_minor']) $balance += self::MONTHLY_LATE_FINE;
        if ($row['amount_minor'] > $balance) throw new HttpError(422, 'The statement amount exceeds the balance.');
    }

    private function statementRows(mixed $csv): array
    {
        if (!is_string($csv) || strlen($csv) > 1_000_000 || trim($csv) === '') throw new HttpError(422, 'Choose a non-empty UTF-8 CSV file up to 1 MB.');
        $file = fopen('php://temp', 'w+');
        fwrite($file, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
        rewind($file);
        try {
            $header = fgetcsv($file, 0, ',', '"', '');
            $aliases = [
                'reference'=>['reference','transactionreference','transactionid','paymentreference'],
                'paid_on'=>['paidon','paymentdate','date','transactiondate'],
                'amount'=>['amount','paidamount','paymentamount','creditamount'],
                'voucher_number'=>['vouchernumber','voucherno','challannumber','challanno'],
                'bill_number'=>['billnumber','1billnumber','1billinvoice','invoicenumber','billid'],
            ];
            $columns = [];
            foreach ($header ?: [] as $index => $name) {
                $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$name));
                foreach ($aliases as $field => $names) {
                    if (!in_array($key, $names, true)) continue;
                    if (isset($columns[$field])) throw new HttpError(422, 'The CSV contains duplicate columns for ' . $field . '.');
                    $columns[$field] = $index;
                }
            }
            if (!isset($columns['reference'], $columns['paid_on'], $columns['amount']) ||
                (!isset($columns['voucher_number']) && !isset($columns['bill_number']))) {
                throw new HttpError(422, 'Use reference, paid_on, amount and either voucher_number or bill_number columns.');
            }
            $rows = [];
            for ($line=2; ($cells=fgetcsv($file, 0, ',', '"', '')) !== false; $line++) {
                if ($cells === [null]) continue;
                if (count($rows) >= 500) throw new HttpError(422, 'Split statements into files with up to 500 payment rows.');
                $row = ['line'=>$line];
                foreach ($columns as $field => $index) $row[$field] = trim($cells[$index] ?? '');
                $rows[] = $row;
            }
            if (!$rows) throw new HttpError(422, 'The CSV has no payment rows.');
            return $rows;
        } finally { fclose($file); }
    }

    private function reviewStatementRows(array $rows): array
    {
        $refs = array_count_values(array_map(fn($row) => $this->bankReferenceKey($row['reference']), $rows));
        $review = [];
        foreach ($rows as $raw) {
            $row = ['line'=>$raw['line'],'reference'=>$raw['reference'],'amount'=>$raw['amount'],'paid_on'=>$raw['paid_on'],
                'voucher_number'=>$raw['voucher_number'] ?? null,'bill_number'=>$raw['bill_number'] ?? null, 'status'=>'review'];
            try {
                $row['reference'] = $this->nullableString($raw['reference'], 100);
                if (!$row['reference'] || $refs[$this->bankReferenceKey($row['reference'])] > 1) throw new HttpError(422, 'Missing reference or duplicate reference in this file.');
                if ($this->bankReferenceExists($row['reference'])) throw new HttpError(409, 'This reference is already recorded.');
                $date = $row['paid_on'];
                if (preg_match('~^(\d{2})[/-](\d{2})[/-](\d{4})$~D', $date, $m)) $date = "$m[3]-$m[2]-$m[1]";
                $row['paid_on'] = $this->nullableDate($date);
                if (!$row['paid_on'] || $row['paid_on'] > date('Y-m-d')) throw new HttpError(422, 'Use a valid payment date up to today.');
                $amount = preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/D', $raw['amount']) ? str_replace(',', '', $raw['amount']) : $raw['amount'];
                $row['amount_minor'] = $this->feeMinor($amount);
                $row['bill_number'] = $this->nullableString($row['bill_number'],100);
                $row['voucher_number'] = $this->nullableString($row['voucher_number'],80);
                $match = $this->matchStatementVoucher($row);
                $row['type'] = $match['type'];
                $row['id'] = $match['id'];
                $this->assertStatementVoucher($row, $match);
                $row['voucher_number'] = $row['type'] === 'monthly' ? $this->monthlyNumber((int)$row['id'])
                    : 'BMSS-A-' . str_pad((string)$row['id'],6,'0',STR_PAD_LEFT);
                $row['student_name'] = $match['student_name'];
                $row['status'] = 'matched';
                $row['message'] = 'Ready for verification.';
            } catch (HttpError $error) { $row['message'] = $error->getMessage(); }
            $review[] = $row;
        }
        return $review;
    }

    private function matchStatementVoucher(array $row): array
    {
        $monthly = 'SELECT "monthly" AS type,id,student_name,bill_number,due_on,total_minor,paid_minor,fine_minor,NULL AS state FROM monthly_fee_vouchers';
        $admission = 'SELECT "admission" AS type,f.id,COALESCE(s.full_name,a.full_name) AS student_name,f.bill_number,f.due_on,f.total_minor,f.paid_minor,0 AS fine_minor,f.state
            FROM admission_fee_challans f LEFT JOIN student_enrollments e ON e.id=f.enrollment_id
            LEFT JOIN students s ON s.id=e.student_id LEFT JOIN admission_applications a ON a.id=f.application_id';
        if ($row['voucher_number'] !== null) {
            if (!preg_match('/^BMSS-([MA])-0*([1-9]\d{0,17})$/iD', $row['voucher_number'], $match)) throw new HttpError(422, 'Use the BMSS challan or voucher number printed on the slip.');
            $query = $this->db->prepare(strtoupper($match[1]) === 'M' ? "$monthly WHERE id=?" : "$admission WHERE f.id=?");
            $query->execute([$match[2]]);
        } elseif ($row['bill_number'] !== null) {
            $query = $this->db->prepare("$monthly WHERE bill_number=? AND total_minor>paid_minor
                UNION ALL $admission WHERE f.bill_number=? AND f.state='issued' AND f.total_minor>f.paid_minor LIMIT 2");
            $query->execute([$row['bill_number'],$row['bill_number']]);
        } else throw new HttpError(422, 'Enter a voucher number or a 1Bill invoice number.');
        $matches = $query->fetchAll();
        if (count($matches) !== 1) throw new HttpError(422, $matches ? 'This invoice matches multiple vouchers. Supply the exact voucher number.' : 'No voucher matches this payment.');
        return $matches[0];
    }
}
