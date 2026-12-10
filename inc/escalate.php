<?php
/* Automatic escalation of overdue complaints.
   Level 1: first time a complaint is overdue -> the HOD of the responsible department (Administrator if the department has no HOD).
   Level 2: still unresolved 3 days after level 1 -> the Administrator.
   Runs whenever staff open their dashboard, and from cron_escalate.php if you schedule it. Safe to run repeatedly. */
function run_escalations(): int {
    $pdo = db(); $done = 0;
    $cands = $pdo->query("SELECT c.complaint_id, c.status, DATEDIFF(CURDATE(), c.due_date) AS od, cat.dept_id
                          FROM complaint c JOIN category cat ON cat.category_id = c.category_id
                          WHERE c.status <> 'Resolved' AND c.due_date < CURDATE()")->fetchAll();
    $hod = $pdo->prepare("SELECT staff_id, name FROM staff WHERE dept_id = ? AND role = 'HOD' AND is_active = TRUE ORDER BY staff_id LIMIT 1");
    $adm = $pdo->query("SELECT staff_id, name FROM staff WHERE role = 'Administrator' AND is_active = TRUE ORDER BY staff_id LIMIT 1")->fetch();
    foreach ($cands as $c) {
        $pdo->beginTransaction();
        $pdo->prepare('SELECT complaint_id FROM complaint WHERE complaint_id = ? FOR UPDATE')->execute([$c['complaint_id']]);   // block double escalation
        $e = $pdo->prepare("SELECT COUNT(*) n, MAX(e.escalated_at) last_at, SUM(s.role = 'Administrator') to_admin
                            FROM escalation e JOIN staff s ON s.staff_id = e.escalated_to WHERE e.complaint_id = ?");
        $e->execute([$c['complaint_id']]); $e = $e->fetch();
        $target = null; $level = 0;
        if ((int)$e['n'] === 0) {
            $hod->execute([$c['dept_id']]); $target = $hod->fetch() ?: $adm; $level = 1;
        } elseif ((int)$e['to_admin'] === 0 && strtotime($e['last_at']) <= time() - 3 * 86400) {
            $target = $adm; $level = 2;
        }
        if ($target) {
            $reason = sprintf('Overdue by %d day%s (level %d)', $c['od'], $c['od'] == 1 ? '' : 's', $level);
            $pdo->prepare('INSERT INTO escalation (complaint_id, escalated_to, reason) VALUES (?,?,?)')->execute([$c['complaint_id'], $target['staff_id'], $reason]);
            add_history((int)$c['complaint_id'], $c['status'], $c['status'], null, 'Escalated to ' . $target['name'] . ': ' . $reason);
            $done++;
        }
        $pdo->commit();
    }
    return $done;
}
