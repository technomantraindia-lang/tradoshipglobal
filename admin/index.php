<?php
// Tradoship Global enquiry desk.
declare(strict_types=1);
require __DIR__ . '/../api/db.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

const STATUSES = ['New', 'Contacted', 'Follow-up', 'Quoted', 'Closed'];
const ADMIN_VERIFY_PHONE = '9157981534';

function e(?string $v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function go(string $to = 'index.php'): never { header('Location: ' . $to); exit; }
function token(): string { return $_SESSION['token'] ??= bin2hex(random_bytes(24)); }
function csrf(): string { return '<input type="hidden" name="token" value="' . token() . '">'; }
function nice(?string $d, string $f = 'd M Y, h:i A'): string { return $d ? date($f, strtotime($d)) : ''; }

/** WhatsApp needs digits with a country code; a bare 10-digit number is treated as Indian. */
function wa_number(string $phone): string
{
    $d = preg_replace('/\D/', '', $phone);
    $d = preg_replace('/^00/', '', $d);
    if (strlen($d) === 11 && $d[0] === '0') $d = substr($d, 1);
    return strlen($d) === 10 && !str_starts_with(trim($phone), '+') ? '91' . $d : $d;
}

$hash = setting('password');
$error = '';

$codeFile = DATA_DIR . '/setup-code.php';
if (!$hash && !is_file($codeFile)) file_put_contents($codeFile, "<?php // Setup code: " . bin2hex(random_bytes(5)) . "\n", LOCK_EX);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(token(), (string) ($_POST['token'] ?? ''))) { http_response_code(400); exit('Session expired. Go back and reload the page.'); }
    $action = (string) ($_POST['action'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $username = trim((string) ($_POST['username'] ?? ''));

    if ($action === 'setup' && !$hash) {
        if (!hash_equals((preg_match('/code: ([a-f0-9]+)/', (string) file_get_contents($codeFile), $m) ? $m[1] : bin2hex(random_bytes(8))), trim((string) ($_POST['code'] ?? '')))) $error = 'That setup code does not match.';
        elseif ($username === '' || strlen($password) < 8) $error = 'Enter a login ID and a password of at least 8 characters.';
        else {
            save_setting('username', $username);
            save_setting('password', password_hash($password, PASSWORD_DEFAULT));
            @unlink($codeFile);
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            go();
        }
    } elseif ($action === 'login' && $hash) {
        [$fails, $since] = array_map('intval', explode('|', setting('fails') ?? '0|0'));
        if (time() - $since > 900) $fails = 0;
        if ($fails >= 8) $error = 'Too many attempts. Wait 15 minutes and try again.';
        elseif (strcasecmp($username, setting('username') ?? '') === 0 && password_verify($password, $hash)) {
            save_setting('fails', '0|0');
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            go();
        } else {
            save_setting('fails', ($fails + 1) . '|' . time());
            $error = 'Wrong login ID or password.';
        }
    } elseif ($action === 'reset_by_phone' && $hash) {
        $verifyDigits = preg_replace('/\D/', '', (string) ($_POST['verify_number'] ?? ''));
        if (!hash_equals(ADMIN_VERIFY_PHONE, $verifyDigits)) {
            $error = 'Verification number does not match. Password was not changed.';
        } elseif (strlen($password) < 8) {
            $error = 'New password must be at least 8 characters.';
        } else {
            save_setting('password', password_hash($password, PASSWORD_DEFAULT));
            save_setting('fails', '0|0');
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['flash'] = 'Admin password updated successfully.';
            go();
        }
    } elseif (!empty($_SESSION['admin'])) {
        if ($action === 'logout') { $_SESSION = []; session_destroy(); go(); }
        if ($action === 'password') {
            $verifyDigits = preg_replace('/\D/', '', (string) ($_POST['verify_number'] ?? ''));
            if (!hash_equals(ADMIN_VERIFY_PHONE, $verifyDigits)) $_SESSION['flash'] = 'Verification number does not match. Password was not changed.';
            elseif (strlen($password) < 8) $_SESSION['flash'] = 'Use at least 8 characters. Nothing was changed.';
            else {
                save_setting('password', password_hash($password, PASSWORD_DEFAULT));
                session_regenerate_id(true);
                $_SESSION['flash'] = 'Password updated successfully.';
            }
            go();
        }
        $id = (int) ($_POST['id'] ?? 0);
        $back = 'index.php?' . http_build_query(array_filter(['status' => $_GET['status'] ?? '', 'q' => $_GET['q'] ?? '', 'due' => $_GET['due'] ?? ''])) . '#e' . $id;
        if ($action === 'follow') {
            $status = in_array($_POST['status'] ?? '', STATUSES, true) ? $_POST['status'] : 'New';
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['follow_up'] ?? '')) ? $_POST['follow_up'] : null;
            $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 1000);
            db()->prepare('UPDATE enquiries SET status = ?, follow_up = ? WHERE id = ?')->execute([$status, $date, $id]);
            if ($note !== '') db()->prepare('INSERT INTO notes (enquiry_id, note, created_at) VALUES (?, ?, ?)')->execute([$id, $note, date('Y-m-d H:i:s')]);
            $_SESSION['flash'] = "Enquiry #$id updated.";
        } elseif ($action === 'delete') {
            db()->prepare('DELETE FROM notes WHERE enquiry_id = ?')->execute([$id]);
            db()->prepare('DELETE FROM enquiries WHERE id = ?')->execute([$id]);
            $_SESSION['flash'] = "Enquiry #$id deleted.";
        }
        go($back);
    }
}

$in = !empty($_SESSION['admin']);
if ($in) {
    $today = date('Y-m-d');
    $status = in_array($_GET['status'] ?? '', STATUSES, true) ? $_GET['status'] : '';
    $due = !empty($_GET['due']);
    $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
    $where = []; $args = [];
    if ($status) { $where[] = 'status = ?'; $args[] = $status; }
    if ($due) { $where[] = 'follow_up IS NOT NULL AND follow_up <= ? AND status <> "Closed"'; $args[] = $today; }
    if ($search !== '') { $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ? OR category LIKE ? OR market LIKE ? OR details LIKE ?)'; array_push($args, ...array_fill(0, 6, "%$search%")); }
    $q = db()->prepare('SELECT * FROM enquiries' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 300');
    $q->execute($args);
    $rows = $q->fetchAll();

    // CSV Export
    if (($_GET['export'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="tradoship-enquiries-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Name', 'Email', 'Phone', 'Category', 'Market', 'Status', 'Follow Up', 'Details', 'Created At']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['id'], $r['name'], $r['email'], $r['phone'], $r['category'], $r['market'], $r['status'], $r['follow_up'], $r['details'], $r['created_at']]);
        }
        fclose($out);
        exit;
    }

    $notes = [];
    foreach (db()->query('SELECT * FROM notes ORDER BY id DESC') as $n) $notes[$n['enquiry_id']][] = $n;
    $counts = db()->query('SELECT status, COUNT(*) FROM enquiries GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    $dq = db()->prepare('SELECT COUNT(*) FROM enquiries WHERE follow_up IS NOT NULL AND follow_up <= ? AND status <> "Closed"');
    $dq->execute([$today]);
    $dueCount = (int) $dq->fetchColumn();
    $totalCount = array_sum($counts);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Admin Enquiry Desk | Tradoship Global</title>
  <link rel="icon" type="image/png" href="../images/home/favicon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="admin.css">
</head>
<body>
<?php if (!$in): ?>
  <main class="gate">
    <div class="gate-card">
      <form method="post" style="display:grid; gap:16px;">
        <img src="../images/logo.png" alt="Tradoship Global" class="gate-logo">
        <h1><?= $hash ? 'Admin Enquiry Desk' : 'Create Admin Password' ?></h1>
        <p class="gate-sub"><?= $hash ? 'Sign in to manage global trade enquiries' : 'First-time setup for Tradoship Global' ?></p>
        <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
        <?= csrf() ?>
        <?php if (!$hash): ?>
          <p style="font-size:0.88rem; color:var(--muted);">Open <b>data/setup-code.php</b> and enter the one-time setup code below.</p>
          <label class="field-label">Setup code<input name="code" required autocomplete="off"></label>
        <?php endif ?>
        <label class="field-label">Login ID<input name="username" required autocomplete="username" autocapitalize="none" placeholder="admin.com"></label>
        <label class="field-label">Password<input type="password" name="password" required minlength="<?= $hash ? 1 : 8 ?>" autocomplete="<?= $hash ? 'current-password' : 'new-password' ?>" placeholder="••••••••"></label>
        <button class="btn btn-gold" name="action" value="<?= $hash ? 'login' : 'setup' ?>"><?= $hash ? 'Sign In to Dashboard' : 'Create Password' ?></button>
      </form>
      <?php if ($hash): ?>
        <details style="border-top:1px solid var(--border); padding-top:14px;">
          <summary style="cursor:pointer; font-size:0.88rem; font-weight:700; color:var(--ocean-500); text-align:center;">Forgot or Change Password?</summary>
          <form method="post" style="display:grid; gap:12px; margin-top:14px;">
            <?= csrf() ?>
            <label class="field-label">Verification Number
              <input type="text" name="verify_number" required inputmode="numeric" placeholder="Enter registered phone number" autocomplete="off">
            </label>
            <label class="field-label">New Password (min 8 chars)
              <input type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="••••••••">
            </label>
            <button class="btn" name="action" value="reset_by_phone">Change Password</button>
          </form>
        </details>
      <?php endif ?>
    </div>
  </main>
<?php else: ?>
  <div class="app-shell">
    <aside class="sidebar">
      <a href="index.php" class="side-brand" title="Tradoship Global Admin">
        <img src="../images/logo.png" alt="Tradoship Global">
      </a>

      <div>
        <div class="side-label">Pipeline</div>
        <nav class="side-nav" aria-label="Filter enquiries">
          <a href="index.php" class="side-link <?= !$status && !$due ? 'on' : '' ?>">
            <span>All Enquiries</span>
            <span class="side-count"><?= $totalCount ?></span>
          </a>
          <a href="?due=1" class="side-link due <?= $due ? 'on' : '' ?>">
            <span>Follow-up Due</span>
            <span class="side-count"><?= $dueCount ?></span>
          </a>
          <?php foreach (STATUSES as $s): ?>
            <a href="?status=<?= urlencode($s) ?>" class="side-link <?= $status === $s ? 'on' : '' ?>">
              <span><?= $s ?></span>
              <span class="side-count"><?= (int) ($counts[$s] ?? 0) ?></span>
            </a>
          <?php endforeach ?>
        </nav>
      </div>

      <div class="side-footer">
        <a href="?<?= http_build_query(array_filter(['status' => $status, 'q' => $search, 'due' => $due ? '1' : '', 'export' => 'csv'])) ?>" class="side-action">
          Export CSV
        </a>
        <a href="../index.html" target="_blank" rel="noopener" class="side-action">
          View Website
        </a>
        <form method="post">
          <?= csrf() ?>
          <button class="side-action" name="action" value="logout">Sign Out</button>
        </form>
      </div>
    </aside>

    <div class="main-area">
      <header class="topbar">
        <div class="topbar-title">
          <h1><?= $status ? e($status) . ' Enquiries' : ($due ? 'Follow-ups Due' : 'Trade Enquiry Desk') ?></h1>
          <p>Signed in as <strong><?= e(setting('username')) ?></strong></p>
        </div>

        <form class="search-bar" method="get">
          <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
          <?php if ($due): ?><input type="hidden" name="due" value="1"><?php endif ?>
          <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search buyer, email, phone, product, market..." aria-label="Search enquiries">
          <button class="btn">Search</button>
          <?php if ($search !== ''): ?><a href="index.php" class="btn btn-outline">Reset</a><?php endif ?>
        </form>
      </header>

      <main class="desk">
        <?php if (!empty($_SESSION['flash'])): ?>
          <p class="flash" role="status"><?= e($_SESSION['flash']) ?></p>
        <?php unset($_SESSION['flash']); endif ?>

        <section class="kpi-grid" aria-label="Summary">
          <div class="kpi-card">
            <div class="kpi-label">Total Enquiries</div>
            <div class="kpi-val"><?= $totalCount ?></div>
          </div>
          <div class="kpi-card gold">
            <div class="kpi-label">New Leads</div>
            <div class="kpi-val"><?= (int) ($counts['New'] ?? 0) ?></div>
          </div>
          <div class="kpi-card green">
            <div class="kpi-label">Quoted</div>
            <div class="kpi-val"><?= (int) ($counts['Quoted'] ?? 0) ?></div>
          </div>
          <div class="kpi-card red">
            <div class="kpi-label">Follow-up Due</div>
            <div class="kpi-val"><?= $dueCount ?></div>
          </div>
        </section>

        <?php if (!$rows): ?>
          <div class="empty">
            <h2>No enquiries found</h2>
            <p>New enquiries submitted on your website will appear here automatically.</p>
          </div>
        <?php else: ?>
          <div class="cards-list">
            <?php foreach ($rows as $r):
                $hello = "Hello {$r['name']}, thank you for your enquiry to Tradoship Global about {$r['category']}. ";
                $late = $r['follow_up'] && $r['follow_up'] <= $today && $r['status'] !== 'Closed';
            ?>
            <article id="e<?= $r['id'] ?>" class="card<?= $late ? ' late' : '' ?>">
              <div class="card-top">
                <div class="card-tags">
                  <span class="badge s-<?= strtolower($r['status']) ?>"><?= e($r['status']) ?></span>
                  <span class="tag-chip">#<?= $r['id'] ?></span>
                  <span class="tag-chip"><?= e($r['category']) ?></span>
                  <span class="tag-chip"><?= e($r['market']) ?></span>
                  <?php if ($late): ?><span class="due-pill">Follow-up Due</span><?php endif ?>
                </div>
                <span class="card-date"><?= nice($r['created_at']) ?></span>
              </div>

              <div class="card-body">
                <div>
                  <h2 class="buyer-name"><?= e($r['name']) ?></h2>
                  <div class="buyer-contact">
                    <span><strong>Phone:</strong> <?= e($r['phone']) ?></span>
                    <span><strong>Email:</strong> <a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></span>
                  </div>
                </div>

                <div class="req-box">
                  <p><?= nl2br(e($r['details'])) ?></p>
                  <?php if ($r['follow_up']): ?>
                    <p class="next-date">Next follow-up: <?= nice($r['follow_up'], 'd M Y') ?></p>
                  <?php endif ?>
                </div>

                <div class="actions">
                  <a class="btn wa" target="_blank" rel="noopener noreferrer" href="https://wa.me/<?= e(wa_number($r['phone'])) ?>?text=<?= rawurlencode($hello) ?>">WhatsApp</a>
                  <a class="btn call" href="tel:+<?= e(wa_number($r['phone'])) ?>">Call</a>
                  <a class="btn mail" href="mailto:<?= e($r['email']) ?>?subject=<?= rawurlencode('Re: Tradoship Global Enquiry - ' . $r['category']) ?>">Email</a>
                </div>
              </div>

              <details class="drawer">
                <summary>Manage Status &amp; Notes<?= !empty($notes[$r['id']]) ? ' (' . count($notes[$r['id']]) . ')' : '' ?></summary>
                <form method="post" class="follow-grid">
                  <?= csrf() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
                  <label class="field-label">Status
                    <select name="status"><?php foreach (STATUSES as $s): ?><option<?= $r['status'] === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach ?></select>
                  </label>
                  <label class="field-label">Next follow-up date
                    <input type="date" name="follow_up" value="<?= e($r['follow_up']) ?>">
                  </label>
                  <label class="field-label wide">Internal note
                    <textarea name="note" rows="2" placeholder="Record quotation sent, pricing, or call outcome..."></textarea>
                  </label>
                  <div class="follow-actions wide">
                    <button class="btn" name="action" value="follow">Save Follow-up</button>
                  </div>
                </form>

                <?php foreach ($notes[$r['id']] ?? [] as $n): ?>
                  <p class="note-item"><span><?= nice($n['created_at']) ?></span><?= nl2br(e($n['note'])) ?></p>
                <?php endforeach ?>

                <form method="post" onsubmit="return confirm('Delete this enquiry permanently?')" style="margin-top:8px;">
                  <?= csrf() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
                  <button class="delete-btn" name="action" value="delete">Delete enquiry</button>
                </form>
              </details>
            </article>
            <?php endforeach ?>
          </div>
        <?php endif ?>

        <details class="account-box">
          <summary style="cursor:pointer; font-weight:700; color:var(--navy-900);">Account Security &mdash; Change Admin Password</summary>
          <form method="post" class="follow-grid" style="margin-top:14px;">
            <?= csrf() ?>
            <label class="field-label">Verification Number<input type="text" name="verify_number" required inputmode="numeric" placeholder="Enter verification number" autocomplete="off"></label>
            <label class="field-label">New password (min 8 chars)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
            <div class="wide"><button class="btn btn-gold" name="action" value="password">Update Password</button></div>
          </form>
        </details>
      </main>
    </div>
  </div>
<?php endif ?>
</body>
</html>
