<?php
declare(strict_types=1);

trait PlannerController
{
    public function plannerViewer(string $action, string $method): void
    {
        $expected = $action === 'page' ? 'GET' : 'POST';
        if (!in_array($action, ['redeem', 'page', 'heartbeat', 'rendered', 'event'], true) || $method !== $expected) throw new HttpError(404, 'Viewer action unavailable.');
        $token = $action === 'redeem' ? ($_POST['token'] ?? '') : ($_SERVER['HTTP_X_SESSION'] ?? '');
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) throw new HttpError(401, 'Viewer session expired.');
        $hash = hash('sha256', $token);
        $query = $this->db->prepare('SELECT g.*, u.role, u.display_name, u.password_hash, u.is_active, u.must_change_password FROM campus_planner_viewer_grants g JOIN users u ON u.id = g.user_id WHERE g.token_hash = ? AND g.kind = ? AND g.expires_at > UTC_TIMESTAMP()');
        $query->execute([$hash, $action === 'redeem' ? 'launch' : 'session']);
        $grant = $query->fetch();
        if (!$grant || !$grant['is_active'] || $grant['must_change_password'] || !in_array($grant['role'], ['teacher', 'admin'], true)
            || !hash_equals($grant['credential_stamp'], hash('sha256', $grant['password_hash']))
            || !hash_equals($grant['restore_epoch'], DatabaseBackups::sessionEpoch())) throw new HttpError(403, 'Planner access has changed.');
        $actor = ['id' => (int)$grant['user_id'], 'name' => $grant['display_name'], 'role' => $grant['role']];
        $planner = $this->readablePlanner((int)$grant['planner_id'], (int)($this->activeYear()['id'] ?? 0), $actor, $actor['role'] === 'admin');
        if ($action === 'redeem') {
            $session = bin2hex(random_bytes(32));
            $this->db->beginTransaction();
            try {
                $claim = $this->db->prepare('DELETE FROM campus_planner_viewer_grants WHERE token_hash = ? AND kind = "launch" AND expires_at > UTC_TIMESTAMP()');
                $claim->execute([$hash]);
                if ($claim->rowCount() !== 1) throw new HttpError(401, 'This viewer link has expired or has already been used.');
                $insert = $this->db->prepare('INSERT INTO campus_planner_viewer_grants (token_hash, user_id, planner_id, credential_stamp, restore_epoch, kind, expires_at) VALUES (?, ?, ?, ?, ?, "session", DATE_ADD(UTC_TIMESTAMP(), INTERVAL 4 HOUR))');
                $insert->execute([hash('sha256', $session), $grant['user_id'], $grant['planner_id'], $grant['credential_stamp'], $grant['restore_epoch']]);
                $this->db->commit();
            } catch (Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
            $title = $this->db->prepare('SELECT title FROM campus_planners WHERE id = ?');
            $title->execute([$grant['planner_id']]);
            Http::json(['ok' => true, 'session' => $session, 'planner' => ['title' => $title->fetchColumn(), 'subject' => '', 'class' => '', 'version' => 1]]);
        }
        if ($action === 'page') {
            $page = $this->positiveId($_GET['number'] ?? '', 'Page');
            if ($page > (int)$planner['page_count']) throw new HttpError(404, 'Page not found.');
            session_write_close();
            $render = $this->renderPlannerPage($this->plannerFile($planner['file_key']), $page, $actor);
            $query->execute([$hash, 'session']);
            $current = $query->fetch();
            if (!$current || !$current['is_active'] || $current['must_change_password'] || $current['role'] !== $actor['role']
                || !hash_equals($current['credential_stamp'], hash('sha256', $current['password_hash']))
                || !hash_equals($current['restore_epoch'], DatabaseBackups::sessionEpoch())) throw new HttpError(403, 'Planner access has changed.');
            $this->readablePlanner((int)$grant['planner_id'], (int)($this->activeYear()['id'] ?? 0), $actor, $actor['role'] === 'admin');
            header('Content-Type: image/jpeg');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            header('X-Page-Count: ' . $planner['page_count']);
            echo $render['jpeg'];
            exit;
        }
        if ($action === 'heartbeat' && ($_POST['closing'] ?? '') === '1') $this->db->prepare('DELETE FROM campus_planner_viewer_grants WHERE token_hash = ?')->execute([$hash]);
        if ($action === 'rendered') $this->writeAudit($actor, 'planner_opened', 'campus_planner', (string)$grant['planner_id']);
        Http::json(['ok' => true]);
    }

    private function planners(string $method, array $parts): void
    {
        $actor = Auth::requireRole('teacher', 'curriculum_team', 'admin', 'super_admin');
        $manage = in_array($actor['role'], ['curriculum_team', 'super_admin'], true);
        $staff = $actor['role'] !== 'teacher';
        $year = $this->activeYear();
        $yearId = (int)($year['id'] ?? 0);
        if ($method === 'GET' && count($parts) === 1) {
            $query = $this->db->prepare('SELECT id, title, page_count, shared_at, withdrawn_at FROM campus_planners
                WHERE academic_year_id = ? AND (? OR withdrawn_at IS NULL) ORDER BY id DESC');
            $query->execute([$yearId, (int)$manage]);
            $targets = $this->plannerOfferings($yearId, $staff ? null : (int)$actor['id']);
            $labels = [];
            foreach ($targets as $target) $labels[$target['id']] = $target['class_name'].' / '.$target['section_name'].' / '.$target['subject_name'];
            $audiences = $this->db->prepare('SELECT po.planner_id, po.offering_id, CONCAT(c.name, " / ", s.name, " / ", sub.name) AS label
                FROM campus_planner_offerings po JOIN campus_planners p ON p.id = po.planner_id
                JOIN subject_offerings so ON so.id = po.offering_id JOIN sections s ON s.id = so.section_id
                JOIN classes c ON c.id = s.class_id JOIN subjects sub ON sub.id = so.subject_id WHERE p.academic_year_id = ?
                ORDER BY c.sort_order, s.name, sub.name');
            $audiences->execute([$yearId]);
            $scopes = $offeringScopes = $classScopes = [];
            foreach ($audiences->fetchAll() as $row) {
                if ($staff || isset($labels[$row['offering_id']])) $scopes[$row['planner_id']][] = $row['label'];
                if ($manage) $offeringScopes[$row['planner_id']][] = (int)$row['offering_id'];
            }
            $legacy = $this->db->prepare('SELECT pc.planner_id, c.id, c.name FROM campus_planner_classes pc
                JOIN campus_planners p ON p.id = pc.planner_id JOIN classes c ON c.id = pc.class_id WHERE p.academic_year_id = ?');
            $legacy->execute([$yearId]);
            $legacyClasses = $staff ? [] : array_column($this->plannerTeacherClasses((int)$actor['id'], $yearId), 'id');
            foreach ($legacy->fetchAll() as $row) {
                if ($staff || in_array($row['id'], $legacyClasses)) $scopes[$row['planner_id']][] = $row['name'].' · Class-wide';
                if ($manage) $classScopes[$row['planner_id']][] = (int)$row['id'];
            }
            $ownFeedback = [];
            if (!$staff) {
                $feedback = $this->db->prepare('SELECT f.planner_id, f.usefulness, f.clarity, f.alignment, f.timing, f.materials, f.comment, f.is_anonymous
                    FROM campus_planner_feedback f JOIN campus_planners p ON p.id = f.planner_id
                    WHERE p.academic_year_id = ? AND f.teacher_id = ?');
                $feedback->execute([$yearId, $actor['id']]);
                $ownFeedback = array_column($feedback->fetchAll(), null, 'planner_id');
            }
            $items = [];
            foreach ($query->fetchAll() as $row) {
                if (!$staff && empty($scopes[$row['id']])) continue;
                $row['classes'] = $scopes[$row['id']] ?? [];
                if ($manage) {
                    $row['offering_ids'] = $offeringScopes[$row['id']] ?? [];
                    $row['class_ids'] = $classScopes[$row['id']] ?? [];
                } elseif (!$staff) {
                    $row['feedback'] = $ownFeedback[$row['id']] ?? null;
                }
                $items[] = $row;
            }
            Http::json(['academic_year' => $year['name'] ?? null, 'can_manage' => $manage,
                'offerings' => $manage ? $targets : [], 'planners' => $items]);
        }

        if ($method === 'GET' && $parts === ['planners', 'feedback'] && $manage) {
            $query = $this->db->prepare('SELECT f.planner_id, f.usefulness, f.clarity, f.alignment, f.timing, f.materials, f.comment,
                    CASE WHEN f.is_anonymous = 0 THEN u.display_name ELSE NULL END AS teacher_name
                FROM campus_planner_feedback f JOIN campus_planners p ON p.id = f.planner_id
                JOIN users u ON u.id = f.teacher_id
                WHERE p.academic_year_id = ? ORDER BY f.planner_id DESC, f.usefulness, f.clarity, f.comment');
            $query->execute([$yearId]);
            Http::json(['feedback' => $query->fetchAll()]);
        }

        if ($method === 'POST' && count($parts) === 3 && $parts[2] === 'feedback' && !$staff) {
            $this->savePlannerFeedback($this->positiveId($parts[1], 'Planner'), $yearId, $actor);
        }

        if ($method === 'GET' && count($parts) === 4 && $parts[2] === 'page') {
            if (!$manage) throw new HttpError(403, 'Open this planner in the protected viewer.');
            $id = $this->positiveId($parts[1], 'Planner');
            $page = $this->positiveId($parts[3], 'Page');
            $planner = $this->readablePlanner($id, $yearId, $actor, $staff);
            if ($page > (int)$planner['page_count']) throw new HttpError(404, 'Page not found.');
            session_write_close();
            $render = $this->renderPlannerPage($this->plannerFile($planner['file_key']), $page, $actor);
            // A withdrawal or assignment change during rendering also blocks delivery.
            $account = $this->db->prepare('SELECT 1 FROM users WHERE id = ? AND role = ? AND is_active = 1 AND must_change_password = 0');
            $account->execute([$actor['id'], $actor['role']]);
            if (!$account->fetchColumn()) throw new HttpError(403, 'Planner access has changed.');
            $this->readablePlanner($id, (int)($this->activeYear()['id'] ?? 0), $actor, $staff);
            if ($page === 1) $this->writeAudit($actor, 'planner_opened', 'campus_planner', (string)$id);
            header('Content-Type: image/jpeg');
            header('Content-Disposition: inline');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            header('Cross-Origin-Resource-Policy: same-origin');
            echo $render['jpeg'];
            exit;
        }

        if ($method === 'POST' && count($parts) === 3 && $parts[2] === 'launch' && !$manage) {
            $id = $this->positiveId($parts[1], 'Planner');
            $this->readablePlanner($id, $yearId, $actor, $staff);
            $token = bin2hex(random_bytes(32));
            $this->db->prepare('DELETE FROM campus_planner_viewer_grants WHERE expires_at < UTC_TIMESTAMP()')->execute();
            $query = $this->db->prepare('INSERT INTO campus_planner_viewer_grants (token_hash, user_id, planner_id, credential_stamp, restore_epoch, kind, expires_at) VALUES (?, ?, ?, ?, ?, "launch", DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 MINUTE))');
            $query->execute([hash('sha256', $token), $actor['id'], $id, $_SESSION['credential_stamp'], DatabaseBackups::sessionEpoch()]);
            Http::json(['token' => $token]);
        }

        if ($method === 'POST' && $manage) {
            if (!$yearId) throw new HttpError(422, 'Set up an active academic year before sharing planners.');
            if (count($parts) === 1) $this->sharePlanner($actor, $yearId);
            if (count($parts) === 3 && $parts[2] === 'withdraw') {
                $id = $this->positiveId($parts[1], 'Planner');
                $this->db->beginTransaction();
                try {
                    $query = $this->db->prepare('UPDATE campus_planners SET withdrawn_at = UTC_TIMESTAMP()
                        WHERE id = ? AND academic_year_id = ? AND withdrawn_at IS NULL');
                    $query->execute([$id, $yearId]);
                    if (!$query->rowCount()) throw new HttpError(404, 'Shared planner not found.');
                    $this->writeAudit($actor, 'planner_withdrawn', 'campus_planner', (string)$id);
                    $this->db->commit();
                } catch (Throwable $error) {
                    $this->db->rollBack();
                    throw $error;
                }
                Http::json(['success' => true]);
            }
        }
        throw new HttpError(403, 'This planner action is unavailable for your account.');
    }

    private function savePlannerFeedback(int $plannerId, int $yearId, array $teacher): void
    {
        $ratings = [];
        foreach (['usefulness', 'clarity', 'alignment', 'timing', 'materials'] as $question) {
            $rating = $_POST[$question] ?? '';
            if (!in_array($rating, ['1', '2', '3', '4', '5'], true)) {
                throw new HttpError(422, 'Choose a satisfaction rating for each question.');
            }
            $ratings[] = $rating;
        }
        $anonymous = $_POST['is_anonymous'] ?? '0';
        $comment = $_POST['comment'] ?? '';
        if (!in_array($anonymous, ['0', '1'], true)
            || !is_string($comment) || !mb_check_encoding($comment, 'UTF-8') || mb_strlen($comment) > 2000) {
            throw new HttpError(422, 'Check the anonymity setting and keep the comment within 2,000 characters.');
        }
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT p.id FROM campus_planners p JOIN academic_years y ON y.id = p.academic_year_id
                WHERE p.id = ? AND p.academic_year_id = ? AND p.withdrawn_at IS NULL AND y.status = "active" FOR UPDATE');
            $lock->execute([$plannerId, $yearId]);
            if (!$lock->fetchColumn()) throw new HttpError(404, 'Planner not found.');
            $this->readablePlanner($plannerId, $yearId, $teacher, false);
            $save = $this->db->prepare('INSERT INTO campus_planner_feedback
                (planner_id, teacher_id, usefulness, clarity, alignment, timing, materials, comment, is_anonymous) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE usefulness = VALUES(usefulness), clarity = VALUES(clarity),
                    alignment = VALUES(alignment), timing = VALUES(timing), materials = VALUES(materials),
                    comment = VALUES(comment), is_anonymous = VALUES(is_anonymous)');
            $save->execute([$plannerId, $teacher['id'], ...$ratings, trim($comment), $anonymous]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        Http::json(['success' => true]);
    }

    private function plannerTeacherClasses(int $teacher, int $year): array
    {
        $query = $this->db->prepare('SELECT DISTINCT c.id FROM classes c JOIN sections s ON s.class_id = c.id
            WHERE c.is_active = 1 AND s.is_active = 1 AND (
                EXISTS (SELECT 1 FROM subject_offerings so JOIN teacher_assignments ta ON ta.offering_id = so.id
                    JOIN subjects sub ON sub.id = so.subject_id AND sub.is_active = 1
                    WHERE so.section_id = s.id AND so.academic_year_id = ? AND so.is_active = 1
                      AND ta.teacher_id = ? AND ta.is_active = 1)
                OR EXISTS (SELECT 1 FROM homeroom_assignments h WHERE h.section_id = s.id
                    AND h.academic_year_id = ? AND h.teacher_id = ? AND h.is_active = 1)
            )');
        $query->execute([$year, $teacher, $year, $teacher]);
        return $query->fetchAll();
    }

    private function plannerOfferings(int $year, ?int $teacher = null): array
    {
        $assignment = $teacher === null ? '' : ' AND EXISTS (SELECT 1 FROM teacher_assignments ta
            WHERE ta.offering_id = so.id AND ta.teacher_id = ? AND ta.is_active = 1)';
        $query = $this->db->prepare('SELECT so.id, c.id AS class_id, c.name AS class_name,
            s.id AS section_id, s.name AS section_name, sub.id AS subject_id, sub.name AS subject_name
            FROM subject_offerings so JOIN sections s ON s.id = so.section_id AND s.is_active = 1
            JOIN classes c ON c.id = s.class_id AND c.is_active = 1
            JOIN subjects sub ON sub.id = so.subject_id AND sub.is_active = 1
            WHERE so.academic_year_id = ? AND so.is_active = 1'.$assignment.'
            ORDER BY c.sort_order, c.name, s.name, sub.name');
        $query->execute($teacher === null ? [$year] : [$year, $teacher]);
        return $query->fetchAll();
    }

    private function readablePlanner(int $id, int $year, array $actor, bool $manage): array
    {
        $query = $this->db->prepare('SELECT id, file_key, page_count FROM campus_planners
            WHERE id = ? AND academic_year_id = ? AND withdrawn_at IS NULL');
        $query->execute([$id, $year]);
        $planner = $query->fetch();
        if ($planner) {
            if ($manage) return $planner;
            $offerings = $this->db->prepare('SELECT offering_id FROM campus_planner_offerings WHERE planner_id = ?');
            $offerings->execute([$id]);
            if (array_intersect($offerings->fetchAll(PDO::FETCH_COLUMN), array_column($this->plannerOfferings($year, (int)$actor['id']), 'id'))) return $planner;
            $classes = $this->db->prepare('SELECT class_id FROM campus_planner_classes WHERE planner_id = ?');
            $classes->execute([$id]);
            if (array_intersect($classes->fetchAll(PDO::FETCH_COLUMN), array_column($this->plannerTeacherClasses((int)$actor['id'], $year), 'id'))) return $planner;
        }
        throw new HttpError(404, 'Planner not found.');
    }

    private function sharePlanner(array $actor, int $year): void
    {
        $title = $this->nullableString($_POST['title'] ?? null, 150);
        $selection = $_POST['offering_ids'] ?? null;
        if (!$title || !is_array($selection) || !$selection || count($selection) > 100) {
            throw new HttpError(422, 'Enter a title and choose a class, section, and subject.');
        }
        $offerings = array_unique(array_map(fn($id) => $this->positiveId($id, 'Subject offering'), $selection));
        $pdf = $_FILES['pdf'] ?? [];
        $tmp = $pdf['tmp_name'] ?? '';
        if (($pdf['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
            || filesize($tmp) > 20 * 1048576 || file_get_contents($tmp, false, null, 0, 5) !== '%PDF-'
            || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'application/pdf') {
            throw new HttpError(422, 'Choose a valid PDF up to 20 MB.');
        }
        try {
            $render = $this->renderPlannerPage($tmp, 1, $actor);
        } catch (RuntimeException $error) {
            if ($error instanceof HttpError) throw $error;
            throw new HttpError(422, 'The PDF could not be opened. Use an unencrypted PDF with up to 300 pages.');
        }
        $key = bin2hex(random_bytes(16));
        $path = $this->plannerFile($key);
        $stored = false;
        $this->db->beginTransaction();
        try {
            $current = $this->db->prepare('SELECT id FROM academic_years WHERE id = ? AND status = "active" FOR UPDATE');
            $current->execute([$year]);
            if (!$current->fetchColumn()) throw new HttpError(409, 'The academic year changed. Reload Planners.');
            $available = array_map('intval', array_column($this->plannerOfferings($year), 'id'));
            if (array_diff($offerings, $available)) throw new HttpError(422, 'Choose active class, section, and subject combinations.');
            if (!move_uploaded_file($tmp, $path)) throw new RuntimeException('Planner storage is unavailable.');
            $stored = true;
            $query = $this->db->prepare('INSERT INTO campus_planners
                (academic_year_id, title, file_key, page_count, shared_by, shared_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())');
            $query->execute([$year, $title, $key, $render['count'], $actor['id']]);
            $id = (int)$this->db->lastInsertId();
            $audience = $this->db->prepare('INSERT INTO campus_planner_offerings (planner_id, offering_id) VALUES (?, ?)');
            foreach ($offerings as $offeringId) $audience->execute([$id, $offeringId]);
            $this->writeAudit($actor, 'planner_shared', 'campus_planner', (string)$id, ['offering_ids' => $offerings]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($stored) unlink($path);
            throw $error;
        }
        Http::json(['id' => $id], 201);
    }

    private function plannerFile(string $key): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $key)) throw new RuntimeException('Invalid planner storage key.');
        $base = DatabaseBackups::directory();
        $folder = $base . DIRECTORY_SEPARATOR . 'planners';
        if (!is_dir($folder) && !mkdir($folder, 0700) && !is_dir($folder)) throw new RuntimeException('Planner storage is unavailable.');
        if (realpath($folder) !== realpath($base) . DIRECTORY_SEPARATOR . 'planners') throw new RuntimeException('Invalid planner storage path.');
        return $folder . '/' . $key . '.pdf';
    }

    private function renderPlannerPage(string $path, int $page, array $actor): array
    {
        $python = getenv('PLANNER_PYTHON') ?: '';
        $font = getenv('PLANNER_FONT') ?: '';
        if (!is_file($python) || !is_file($font) || !function_exists('proc_open')) {
            throw new HttpError(503, 'The planner renderer is unavailable. Contact IT Support.');
        }

        $slot = null;
        for ($i = 0; $i < 4; $i++) {
            $candidate = @fopen(DatabaseBackups::directory() . "/planner-render-$i.lock", 'c');
            if (!$candidate) continue;
            if (flock($candidate, LOCK_EX | LOCK_NB)) { $slot = $candidate; break; }
            fclose($candidate);
        }
        if (!$slot) throw new HttpError(503, 'The planner renderer is busy. Try again shortly.');

        $output = null;
        $process = null;
        $pipes = [];
        try {
            $output = tempnam(sys_get_temp_dir(), 'pv-page-');
            if ($output === false) throw new RuntimeException('Could not allocate renderer output.');
            $process = proc_open([$python, '-I', dirname(__DIR__) . '/bin/render-planner-page.py'],
                [0 => ['pipe', 'r'], 1 => ['file', $output, 'wb'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']],
                $pipes, dirname(__DIR__), null, ['bypass_shell' => true]);
            if (!is_resource($process)) throw new RuntimeException('Could not start the server renderer.');
            $request = json_encode([
                'path' => $path, 'page' => $page, 'font' => $font,
                'name' => $actor['name'],
                'account' => 'Account #' . $actor['id'],
                'opened' => date('Y-m-d H:i T'),
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            if (fwrite($pipes[0], $request) !== strlen($request)) throw new RuntimeException('Could not send the render request.');
            fclose($pipes[0]);
            $deadline = hrtime(true) + 10_000_000_000;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) break;
                if (hrtime(true) >= $deadline) throw new RuntimeException('Rendering this page timed out.');
                usleep(20_000);
            } while (true);
            if ($status['exitcode'] === 3) throw new RuntimeException('Page unavailable or PDF exceeds the viewer limits.');
            if ($status['exitcode'] !== 0) throw new RuntimeException('The PDF could not be rendered.');
            $data = file_get_contents($output, false, null, 0, 5 * 1048576 + 1);
            if (!is_string($data) || strlen($data) > 5 * 1048576
                || !preg_match('/\A([1-9][0-9]{0,2})\r?\n\xFF\xD8\xFF/', $data, $matches)
                || (int)$matches[1] > 300) throw new RuntimeException('The server renderer returned an invalid page.');
            return ['count' => (int)$matches[1], 'jpeg' => substr($data, strpos($data, "\n") + 1)];
        } finally {
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            if (is_resource($process)) {
                if (proc_get_status($process)['running']) proc_terminate($process, 9);
                proc_close($process);
            }
            if ($output) @unlink($output);
            fclose($slot);
        }
    }
}
