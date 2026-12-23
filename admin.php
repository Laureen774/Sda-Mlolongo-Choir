<?php
require __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
$cfg = require __DIR__ . '/config.php';
$db = db();
$storedHash = $db->prepare('SELECT setting_value FROM admin_settings WHERE setting_key=?');
$storedHash->execute(['admin_password_hash']);
$passwordHash = $storedHash->fetchColumn();
if ($passwordHash === false || $passwordHash === '') $passwordHash = $cfg['admin_password_hash'];

if (isset($_GET['logout'])) { session_destroy(); header('Location: ' . ($_SERVER['PHP_SELF'] ?? 'admin.php')); exit; }
if (isset($_POST['password'])) {
    if (password_verify($_POST['password'], $passwordHash)) { $_SESSION['ok'] = true; $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    else { $error = 'Wrong password'; }
}
if (empty($_SESSION['ok'])) { ?>
<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Choir Admin</title>
<body style="font-family:sans-serif;max-width:320px;margin:80px auto">
<h2>Choir Admin</h2>
<?php if (!empty($error)) echo "<p style='color:red'>$error</p>"; ?>
<form method="post"><input type="password" name="password" placeholder="Password" style="width:100%;padding:8px" autofocus>
<button style="margin-top:10px;padding:8px 16px">Login</button></form>
<?php exit; }

// Admin-managed application rules
if (($_POST['action'] ?? '') === 'save_rules' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $rulesInput = trim($_POST['rules'] ?? '');
    if ($rulesInput === '' || mb_strlen($rulesInput) > 20000) $rulesError = 'Rules must contain text and be no longer than 20,000 characters.';
    else { db()->prepare('UPDATE choir_rules SET content=? WHERE id=1')->execute([$rulesInput]); $rulesSaved = true; }
}
if (($_POST['action'] ?? '') === 'change_password' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $current = (string)($_POST['current_password'] ?? '');
    $next = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if (!password_verify($current, $passwordHash)) $passwordError = 'Current password is incorrect.';
    elseif (strlen($next) < 8) $passwordError = 'Choose a password with at least 8 characters.';
    elseif ($next !== $confirm) $passwordError = 'The new passwords do not match.';
    else {
        $passwordHash = password_hash($next, PASSWORD_DEFAULT);
        $update = $db->prepare('UPDATE admin_settings SET setting_value=? WHERE setting_key=?');
        $update->execute([$passwordHash, 'admin_password_hash']);
        $check = $db->prepare('SELECT setting_value FROM admin_settings WHERE setting_key=?');
        $check->execute(['admin_password_hash']);
        if ($check->fetchColumn() === false) {
            $db->prepare('INSERT INTO admin_settings (setting_key, setting_value) VALUES (?, ?)')->execute(['admin_password_hash', $passwordHash]);
        }
        $passwordSaved = true;
    }
}
// Delete unpaid applicants
if (($_POST['action'] ?? '') === 'delete_unpaid' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    db()->exec("DELETE FROM applicants WHERE status <> 'paid'");
    header('Location: ' . ($_SERVER['PHP_SELF'] ?? 'admin.php')); exit;
}
// Delete one applicant
if (($_POST['action'] ?? '') === 'delete_one' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        db()->prepare('DELETE FROM applicants WHERE id=?')->execute([$id]);
    }
    header('Location: ' . ($_SERVER['PHP_SELF'] ?? 'admin.php')); exit;
}
if (($_POST['action'] ?? '') === 'signoff' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $role = $_POST['role'] ?? '';
    $nm = trim($_POST['signer'] ?? '');
    if (in_array($role, ['elder','director'], true) && $nm !== '') {
        db()->prepare("UPDATE applicants SET {$role}_name=?, {$role}_date=? WHERE id=?")
            ->execute([$nm, date('d M Y'), (int)$_POST['id']]);
    }
    header('Location: ' . ($_SERVER['PHP_SELF'] ?? 'admin.php')); exit;
}

$rows = db()->query('SELECT * FROM applicants ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$rules = db()->query('SELECT content FROM choir_rules WHERE id=1')->fetchColumn();

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="choir_applicants.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['Name','Phone','Voice','Status','Receipt','Amount','Applied','Paid','Elder','Elder date','Director','Director date']);
    foreach ($rows as $r) fputcsv($o, [$r['name'],$r['phone'],$r['voice'],$r['status'],$r['receipt'],$r['amount'],$r['created_at'],$r['paid_at'],$r['elder_name'],$r['elder_date'],$r['director_name'],$r['director_date']]);
    exit;
}
if (isset($_GET['pdf'])) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Choir Register</title>';
    echo '<style>body{font-family:sans-serif;margin:20px}table{border-collapse:collapse;width:100%;font-size:12px}th,td{border:1px solid #999;padding:6px}th{background:#173675;color:#fff}@media print{button{display:none}}</style>';
    echo '<script>window.onload=function(){window.print();}</script></head><body>';
    echo '<h2 style="text-align:center;font-size:22px">MLOLONGO CENTRAL CHURCH CHOIR</h2>';
    echo '<p style="font-size:14px"><b>Applications and Payment Summary</b></p>';
    $paidN = count(array_filter($rows, fn($r) => $r["status"] === "paid"));
    $totAmt = array_sum(array_column($rows, "amount"));
    echo '<p style="font-size:11px;color:#666">Total applicants: ' . count($rows) . ' &nbsp;·&nbsp; Paid: ' . $paidN . ' &nbsp;·&nbsp; Unpaid: ' . (count($rows) - $paidN) . ' &nbsp;·&nbsp; Collected: KES ' . number_format($totAmt) . '</p>';
    echo '<table><tr><th>#</th><th>Name</th><th>Phone</th><th>Voice</th><th>Status</th><th>Receipt</th><th>Amount</th><th>Applied</th></tr>';
    $pn = 1;
    foreach ($rows as $r) {
        echo '<tr><td>'.$pn++.'</td><td>'.htmlspecialchars($r['name']).'</td><td>'.htmlspecialchars($r['phone']).'</td><td>'.htmlspecialchars($r['voice']).'</td><td>'.htmlspecialchars($r['status']).'</td><td>'.htmlspecialchars($r['receipt']).'</td><td>'.htmlspecialchars($r['amount']).'</td><td>'.htmlspecialchars($r['created_at']).'</td></tr>';
    }
    echo '</table>';
    echo '<h3 style="margin-top:40px">APPROVAL AND ACKNOWLEDGEMENT</h3>';
    echo '<p style="margin:20px 0;font-size:12px">We/I hereby acknowledge the applications of the above members of the church choir 2027. Their proposed appointments are hereby recommended for further consideration and approval by the Church Board and subsequent ratification during the Church Business Meeting.</p>';
    echo '<p style="margin:20px 0;font-size:12px"><b>1. Elder in Charge</b><br>Name: ..................................<br>Signature: ...................................<br>Date: .....................................&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Stamp: ....................</p>';
    echo '<p style="margin:20px 0;font-size:12px"><b>2. Choir Director</b><br>Name: ....................................................<br>Signature: ..................................<br>Date: ......................................</p>';
    echo '</body></html>';
    exit;
}
$total = array_sum(array_column($rows, 'amount'));
$paid = count(array_filter($rows, fn($r) => $r['status'] === 'paid'));
$e = fn($s) => htmlspecialchars((string)$s);
function signcell($r, $role, $csrf) {
    $nm = $r[$role . '_name'];
    if ($nm) return '✔ ' . htmlspecialchars($nm) . '<br><small>' . htmlspecialchars($r[$role . '_date']) . '</small>';
    return '<form method="post" style="display:flex;gap:4px">'
         . '<input type="hidden" name="action" value="signoff"><input type="hidden" name="csrf" value="' . $csrf . '">'
         . '<input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="role" value="' . $role . '">'
         . '<input name="signer" placeholder="Your name" required style="width:100px;padding:4px">'
         . '<button style="padding:4px 8px">Sign</button></form>';
}
?>
<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="manifest" href="/admin/manifest.webmanifest"><meta name="theme-color" content="#173675">
<meta http-equiv="refresh" content="60">
<title>Choir Applications</title>
<style>
*{box-sizing:border-box}body{font-family:'Segoe UI',system-ui,sans-serif;margin:0;background:#f1f5f9;color:#0f172a}
.shell{max-width:1320px;margin:auto;padding:28px}
.top{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:24px 28px;background:#fff;border-radius:16px;box-shadow:0 4px 24px #0f172a0d;margin-bottom:20px}
.top h1{font-size:24px;margin:0;color:#1e3a8a;font-weight:700}
.top p,.muted{margin:5px 0 0;color:#64748b}
.actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.btn{display:inline-flex;gap:8px;align-items:center;text-decoration:none;border:0;border-radius:10px;padding:10px 16px;background:#1e3a8a;color:#fff;font:600 14px system-ui;cursor:pointer;transition:.15s}
.btn:hover{background:#1e40af;transform:translateY(-1px)}
.btn.secondary{background:#eef2ff;color:#1e3a8a}.btn.secondary:hover{background:#dbeafe}
.icon{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2}
.panel{background:#fff;margin:18px 0;padding:24px;border-radius:16px;box-shadow:0 4px 24px #0f172a0d}
.panel h2{margin:0;color:#1e3a8a;font-size:18px;font-weight:700}
.muted{margin:6px 0 14px}
.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin:20px 0}
.card{background:#fff;padding:20px;border-radius:16px;box-shadow:0 4px 24px #0f172a0d;border:1px solid #e2e8f0}
.card span{display:block;color:#64748b;font-size:13px;font-weight:500}
.card b{display:block;font-size:28px;margin-top:6px;color:#1e3a8a;font-weight:700}
table{border-collapse:collapse;width:100%;font-size:14px}
th,td{border-bottom:1px solid #e2e8f0;padding:12px 10px;text-align:left;vertical-align:top}
th{background:#f8fafc;color:#475569;white-space:nowrap;font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.4px}
.s{padding:4px 10px;border-radius:20px;font-size:12px;font-weight:600}
.paid{background:#dcfce7;color:#166534}.pending,.prompt_sent{background:#fef9c3;color:#854d0e}
.failed,.push_failed,.bad_phone{background:#fee2e2;color:#991b1b}
.wrap{overflow:auto;border-radius:12px;border:1px solid #e2e8f0}
.sig{height:40px;border:1px solid #e2e8f0;background:#fff;border-radius:6px}
textarea{width:100%;min-height:300px;padding:14px;border:1px solid #d7dce7;border-radius:12px;font:14px/1.6 system-ui,sans-serif;resize:vertical}
.rule-help{padding:12px;background:#f5f7ff;border-radius:10px;color:#53627d;font-size:13px;margin:12px 0}
.notice{padding:11px 14px;border-radius:9px;margin:10px 0}.good{background:#dcfce7;color:#166534}.bad{background:#fee2e2;color:#991b1b}
.password-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.password-grid label{display:grid;gap:5px;font-size:13px;color:#475569}
.password-grid input{border:1px solid #d7dce7;border-radius:8px;padding:10px;font:inherit}
.save-row{display:flex;justify-content:flex-end;margin-top:12px}
@media(max-width:760px){.shell{padding:12px}.top{align-items:flex-start;flex-direction:column;gap:12px}.actions{width:100%;justify-content:flex-start;flex-wrap:wrap}.btn{width:48%;font-size:13px;padding:8px 10px}.cards{grid-template-columns:repeat(2,1fr);gap:12px}.card{padding:16px}.card b{font-size:22px}.panel{margin:12px 0;padding:16px;border-radius:12px}.table-responsive{width:100%;overflow-x:auto}.table-responsive table{min-width:700px}.password-grid{grid-template-columns:1fr}th,td{padding:8px;font-size:12px}header.top{padding:16px 20px}}
</style>
<main class="shell"><header class="top"><div><h1>Mlolongo Central Choir</h1><p>Applications and payment overview</p></div><nav class="actions"><a class="btn secondary" href="?pdf=1">Download PDF</a><a class="btn secondary" href="#change-password" id="chgBtn"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8-8 2 2-2 2 2 2-2 2-2-2-3.2 3.2"/></svg>Change password</a><a class="btn" href="?logout=1">Log out</a></nav></header>
<section class="cards"><div class="card"><span>Total applicants</span><b><?= count($rows) ?></b></div><div class="card"><span>Paid</span><b><?= $paid ?></b></div><div class="card"><span>Unpaid</span><b><?= count($rows) - $paid ?></b></div><div class="card"><span>Collected</span><b>KES <?= number_format($total) ?></b></div></section>
<section class="panel"><h2>Application rules</h2><p class="muted">These rules appear on the applicant form. Use numbered headings and blank lines to separate topics.</p><div class="rule-help">Tip: use headings like “1. Attendance”. Put meeting days on separate lines and uniform lists under “Ladies:” and “Men:”.</div>
<?php if (!empty($rulesSaved)): ?><p style="color:#166534">Rules saved.</p><?php endif; ?>
<?php if (!empty($rulesError)): ?><p style="color:#991b1b"><?= $e($rulesError) ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="action" value="save_rules"><input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>">
<textarea name="rules" required maxlength="20000"><?= $e($rules) ?></textarea><div class="save-row"><button class="btn" type="submit">Save application rules</button></div></form>
</section>
<section class="panel" id="change-password" style="display:none"><h2>Change admin password</h2><p class="muted">Choose a new password with at least 8 characters.</p><?php if (!empty($passwordSaved)): ?><p class="notice good">Password changed.</p><?php endif; ?><?php if (!empty($passwordError)): ?><p class="notice bad"><?= $e($passwordError) ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="action" value="change_password"><input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>"><div class="password-grid"><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>New password<input type="password" name="new_password" minlength="8" required autocomplete="new-password"></label><label>Confirm new password<input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label></div><div class="save-row"><button class="btn" type="submit">Update password</button></div></form></section>
<section class="panel"><h2>Applicants</h2><p class="muted">Most recent applications appear first. Page refreshes every minute.</p>
<form method="post" style="margin-bottom:10px"><input type="hidden" name="action" value="delete_unpaid"><input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>"><button class="btn secondary" type="submit" onclick="return confirm('Delete all unpaid applicants?')">Delete unpaid</button></form><div class="table-responsive"><table>
<tr><th>#</th><th>Name</th><th>Phone</th><th>Voice</th><th>Signature</th><th>Payment</th><th>Receipt</th><th>Applied</th><th>Delete</th></tr>
<?php $n = 1; foreach ($rows as $r): ?>
<tr><td><?= $n++ ?></td><td><?= $e($r['name']) ?></td><td><?= $e($r['phone']) ?></td><td><?= $e($r['voice']) ?></td>
<td><?php if ($r['signature']): ?><a href="sign.php?id=<?= $r['id'] ?>" target="_blank"><img class="sig" src="sign.php?id=<?= $r['id'] ?>" alt="signature"></a><?php endif; ?></td>
<td><span class="s <?= $e($r['status']) ?>"><?= $e($r['status']) ?></span></td>
<td><?= $e($r['receipt']) ?></td>
<td><?= $e($r['created_at']) ?></td>
<td><form method="post" style="margin:0"><input type="hidden" name="action" value="delete_one"><input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn secondary" type="submit" style="font-size:11px;padding:4px 8px" onclick="return confirm('Delete this applicant?')">Delete</button></form></td></tr>
<?php endforeach; ?>
</table></div></section>
<script>
const btn=document.getElementById('chgBtn'),panel=document.getElementById('change-password');
btn.addEventListener('click',e=>{ e.preventDefault(); const hidden=panel.style.display==='none'; panel.style.display=hidden?'block':'none'; btn.textContent=hidden?'Hide':'Change password'; });
</script></main>
