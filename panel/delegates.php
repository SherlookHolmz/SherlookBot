<?php
require_once __DIR__.'/inc/config.php';
require_once __DIR__.'/../lib/delegates.php';
require_auth();
$owner=$pdo->prepare("SELECT id_admin FROM admin WHERE username=? AND rule='administrator'");
$owner->execute([$_SESSION['admin_user']]);
if ((string)$owner->fetchColumn()!==(string)$adminnumber) { http_response_code(403); exit('دسترسی ندارید.'); }
$message='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check_post();
    $id=trim((string)($_POST['id']??''));
    $action=(string)($_POST['action']??'');
    $submitted=is_array($_POST['permissions']??null)?array_filter($_POST['permissions'],'is_string'):[];
    $permissions=array_values(array_intersect(array_keys(SHERLOCK_PERMISSIONS),$submitted));
    if (!preg_match('/^[1-9][0-9]{4,15}$/D',$id) || $id===(string)$adminnumber) {
        $message='شناسه معتبر وارد کنید.';
    } elseif (!in_array($action,['save','remove'],true)) {
        $message='درخواست نامعتبر است.';
    } else {
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare("SELECT rule FROM admin WHERE id_admin=? FOR UPDATE");
            $q->execute([$id]); $role=$q->fetchColumn();
            if ($role!==false && $role!=='delegate') throw new DomainException('این شناسه نقش مدیریتی دیگری دارد.');
            if ($action==='remove') {
                if ($role==='delegate') {
                    $pdo->prepare("DELETE FROM sherlock_delegates WHERE admin_id=?")->execute([$id]);
                    $pdo->prepare("DELETE FROM sherlock_delegate_state WHERE admin_id=?")->execute([$id]);
                    $pdo->prepare("DELETE FROM admin WHERE id_admin=? AND rule='delegate'")->execute([$id]);
                }
            } else {
                if (!$permissions) throw new DomainException('حداقل یک دسترسی انتخاب کنید.');
                if ($role===false) {
                    $pdo->prepare("INSERT INTO admin(id_admin,username,password,rule) VALUES(?,?,?,'delegate')")
                        ->execute([$id,'delegate_'.$id,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
                }
                $pdo->prepare("INSERT INTO sherlock_delegates(admin_id,permissions) VALUES(?,?)
                    ON DUPLICATE KEY UPDATE permissions=VALUES(permissions)")->execute([$id,json_encode($permissions)]);
                $pdo->prepare("DELETE FROM sherlock_delegate_state WHERE admin_id=?")->execute([$id]);
            }
            sherlockDelegateAudit($pdo,$adminnumber,'permissions.'.$action,$id,json_encode($permissions));
            $pdo->commit();
            header('Location: delegates.php?saved=1'); exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message=$e instanceof DomainException ? $e->getMessage() : 'ذخیره انجام نشد.';
        }
    }
}
$rows=$pdo->query("SELECT d.admin_id,d.permissions FROM sherlock_delegates d
    JOIN admin a ON a.id_admin COLLATE utf8mb4_unicode_ci=d.admin_id COLLATE utf8mb4_unicode_ci WHERE a.rule='delegate' ORDER BY d.admin_id")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='دسترسی ادمین‌ها'; $activeNav='settings';
include __DIR__.'/inc/layout_head.php';
?>
<div class="card">
  <h2>دسترسی ادمین‌ها</h2>
  <p>دسترسی ادمین محدود فقط در گفت‌وگوی خصوصی ربات و با دستور /manage فعال است.</p>
  <?php if ($message || isset($_GET['saved'])): ?><p><?= htmlspecialchars($message ?: 'ذخیره شد.') ?></p><?php endif; ?>
  <?php foreach (array_merge($rows,[['admin_id'=>'','permissions'=>'[]']]) as $row):
    $selected=json_decode($row['permissions'],true) ?: []; ?>
  <form method="post" style="border-top:1px solid var(--bd);padding:16px 0">
    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
    <label>شناسه تلگرام <input class="input" name="id" required
      value="<?= htmlspecialchars($row['admin_id']) ?>" <?= $row['admin_id']!==''?'readonly':'' ?>></label>
    <?php foreach (SHERLOCK_PERMISSIONS as $key=>$label): ?>
    <p><label><input type="checkbox" name="permissions[]" value="<?= htmlspecialchars($key) ?>"
      <?= in_array($key,$selected,true)?'checked':'' ?>> <?= htmlspecialchars($label) ?></label></p>
    <?php endforeach; ?>
    <button class="btn" name="action" value="save">ذخیره</button>
    <?php if ($row['admin_id']!==''): ?><button class="btn" name="action" value="remove"
      onclick="return confirm('دسترسی حذف شود؟')">حذف دسترسی</button><?php endif; ?>
  </form>
  <?php endforeach; ?>
  <a href="settings.php">بازگشت به تنظیمات</a>
</div>
<?php include __DIR__.'/inc/layout_foot.php'; ?>
