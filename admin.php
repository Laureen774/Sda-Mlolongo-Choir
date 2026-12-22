<?php
require __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
$cfg = require __DIR__ . '/config.php';

if (isset($_GET['logout'])) { session_destroy(); header('Location: ' . ($_SERVER['PHP_SELF'] ?? 'admin.php')); exit; }
if (isset($_POST['password'])) {
    if (password_verify($_POST['password'], $cfg['admin_password_hash'])) { $_SESSION['ok'] = true; $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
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
// Elder / Director sign-off
if (($_POST['action'] ?? '') === 'signoff' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $role = $_POST['role'] ?? '';
    $nm = trim($_POST['signer'] ?? '');
    if (in_array($role, ['elder','director'], true) && $nm !== '') {
        db()->prepare("UPDATE applicants SET {$role}_name=?, {$role}_date=? WHERE id=?")
            ->execute([$nm, date('d M Y'), (int)$_POST['id']]);
    }
    header('Location: ' . ($_SERVER['PHP_SELF'] ?? 'admin.php')); exit;
}

$rows = db()->query('SELECT * FROM applicants ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
$rules = db()->query('SELECT content FROM choir_rules WHERE id=1')->fetchColumn();

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="choir_applicants.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['Name','Phone','Voice','Status','Receipt','Amount','Applied','Paid','Elder','Elder date','Director','Director date']);
    foreach ($rows as $r) fputcsv($o, [$r['name'],$r['phone'],$r['voice'],$r['status'],$r['receipt'],$r['amount'],$r['created_at'],$r['paid_at'],$r['elder_name'],$r['elder_date'],$r['director_name'],$r['director_date']]);
    exit;
}
$paid = count(array_filter($rows, fn($r) => $r['status'] === 'paid'));
$total = array_sum(array_column($rows, 'amount'));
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
<meta http-equiv="refresh" content="60">
<title>Choir Applications</title>
<style>
body{font-family:system-ui,sans-serif;margin:20px;color:#222}
.cards{display:flex;gap:12px;flex-wrap:wrap;margin:16px 0}
.card{background:#f1f5f9;padding:12px 18px;border-radius:8px}
.card b{display:block;font-size:22px}
table{border-collapse:collapse;width:100%;font-size:14px}
th,td{border-bottom:1px solid #ddd;padding:8px;text-align:left;vertical-align:top}
th{background:#1e3a8a;color:#fff}
.s{padding:2px 8px;border-radius:10px;font-size:12px}
.paid{background:#dcfce7;color:#166534}.pending,.prompt_sent{background:#fef9c3;color:#854d0e}
.failed,.push_failed,.bad_phone{background:#fee2e2;color:#991b1b}
.wrap{overflow-x:auto}
.sig{height:40px;border:1px solid #ddd;background:#fff}
textarea{width:100%;min-height:300px;padding:10px;font:14px/1.5 system-ui,sans-serif}
</style>
<h2>Mlolongo Central Choir Applications</h2>
<a href="?csv=1">Download CSV</a> · <a href="?logout=1">Logout</a>
<section style="max-width:900px;margin:20px 0;padding:16px;background:#f1f5f9;border-radius:8px">
<h3>Application rules</h3><p>Edit the text shown to applicants. Use blank lines to separate paragraphs.</p>
<?php if (!empty($rulesSaved)): ?><p style="color:#166534">Rules saved.</p><?php endif; ?>
<?php if (!empty($rulesError)): ?><p style="color:#991b1b"><?= $e($rulesError) ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="action" value="save_rules"><input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>">
<textarea name="rules" required maxlength="20000"><?= $e($rules) ?></textarea><button style="padding:9px 16px;margin-top:8px">Save rules</button></form>
</section>
<div class="cards">
  <div class="card"><b><?= count($rows) ?></b>Applicants</div>
  <div class="card"><b><?= $paid ?></b>Paid</div>
  <div class="card"><b><?= count($rows) - $paid ?></b>Unpaid</div>
  <div class="card"><b>KES <?= number_format($total) ?></b>Collected</div>
</div>
<div class="wrap"><table>
<tr><th>#</th><th>Name</th><th>Phone</th><th>Voice</th><th>Signature</th><th>Payment</th><th>Receipt</th><th>Elder in charge</th><th>Choir director</th><th>Applied</th></tr>
<?php foreach ($rows as $r): ?>
<tr><td><?= $r['id'] ?></td><td><?= $e($r['name']) ?></td><td><?= $e($r['phone']) ?></td><td><?= $e($r['voice']) ?></td>
<td><?php if ($r['signature']): ?><a href="sign.php?id=<?= $r['id'] ?>" target="_blank"><img class="sig" src="sign.php?id=<?= $r['id'] ?>" alt="signature"></a><?php endif; ?></td>
<td><span class="s <?= $e($r['status']) ?>"><?= $e($r['status']) ?></span></td>
<td><?= $e($r['receipt']) ?></td>
<td><?= signcell($r, 'elder', $_SESSION['csrf']) ?></td>
<td><?= signcell($r, 'director', $_SESSION['csrf']) ?></td>
<td><?= $e($r['created_at']) ?></td></tr>
<?php endforeach; ?>
</table></div>
