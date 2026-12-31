<?php
const SHERLOCK_PERMISSIONS = [
    'service.time'=>'افزایش زمان سرویس',
    'service.volume'=>'افزایش حجم سرویس',
    'payment.approve'=>'مشاهده و تأیید فیش کارت‌به‌کارت',
];

function sherlockIsDelegate(PDO $pdo, $id): bool
{
    $q=$pdo->prepare("SELECT rule FROM admin WHERE id_admin=?");
    $q->execute([(string)$id]);
    return $q->fetchColumn()==='delegate';
}

function sherlockDelegateCan(PDO $pdo, $id, string $permission): bool
{
    if (!isset(SHERLOCK_PERMISSIONS[$permission])) return false;
    $q=$pdo->prepare("SELECT d.permissions FROM sherlock_delegates d JOIN admin a ON a.id_admin COLLATE utf8mb4_unicode_ci=d.admin_id COLLATE utf8mb4_unicode_ci
        WHERE d.admin_id=? AND a.rule='delegate'");
    $q->execute([(string)$id]);
    $permissions=json_decode((string)$q->fetchColumn(),true);
    return is_array($permissions) && in_array($permission,$permissions,true);
}

function sherlockDelegateAudit(PDO $pdo, $actor, string $action, string $target, string $detail): void
{
    $pdo->prepare("INSERT INTO sherlock_delegate_audit(actor,action,target,detail) VALUES(?,?,?,?)")
        ->execute([(string)$actor,$action,$target,$detail]);
}

function sherlockRememberReceipt(PDO $pdo, string $order, $file): void
{
    if (!is_string($file) || $file==='') return;
    $pdo->prepare("INSERT INTO sherlock_receipt_files(id_order,file_id) VALUES(?,?)
        ON DUPLICATE KEY UPDATE file_id=VALUES(file_id)")->execute([$order,$file]);
}

function sherlockDelegateState(PDO $pdo, string $id, string $action, string $token, array $payload): void
{
    $pdo->prepare("INSERT INTO sherlock_delegate_state(admin_id,action,token,payload,expires_at) VALUES(?,?,?,?,?)
        ON DUPLICATE KEY UPDATE action=VALUES(action),token=VALUES(token),payload=VALUES(payload),expires_at=VALUES(expires_at)")
        ->execute([$id,$action,$token,json_encode($payload),time()+600]);
}

function sherlockDelegateKeyboard(array $rows): string
{
    return json_encode(['inline_keyboard'=>$rows],JSON_UNESCAPED_UNICODE);
}

// Returns an approved legacy payment callback only after checking the live permission and receipt.
function sherlockDelegateHandle(PDO $pdo, string $id, string $callback, string $text, $callbackId, $manager): ?string
{
    $send=static fn($message,$keys=null)=>sendmessage($id,$message,$keys,'HTML');
    $can=static fn($permission)=>sherlockDelegateCan($pdo,$id,$permission);
    $menu=[];
    foreach (['service.time'=>['افزایش زمان','sd:time'], 'service.volume'=>['افزایش حجم','sd:volume'],
              'payment.approve'=>['فیش‌های در انتظار','sd:receipts']] as $p=>[$label,$data]) {
        if ($can($p)) $menu[]=[['text'=>$label,'callback_data'=>$data]];
    }
    if (in_array($text,['/manage','/admin','/start'],true) || $callback==='sd:menu') {
        if ($callbackId) telegram('answerCallbackQuery',['callback_query_id'=>$callbackId]);
        $send($menu ? 'مدیریت شرلوک' : 'دسترسی فعالی ندارید.',sherlockDelegateKeyboard($menu));
        return null;
    }
    if ($callbackId) telegram('answerCallbackQuery',['callback_query_id'=>$callbackId]);
    if (in_array($callback,['sd:time','sd:volume'],true)) {
        $action=substr($callback,3);
        if (!$can('service.'.$action)) { $send('دسترسی ندارید.'); return null; }
        sherlockDelegateState($pdo,$id,$action,'',['stage'=>'input']);
        $send('شناسه فاکتور و مقدار افزایش را با فاصله بفرستید. واحد '.($action==='time'?'روز':'گیگابایت').' است.');
        return null;
    }
    if ($callback==='sd:receipts') {
        if (!$can('payment.approve')) { $send('دسترسی ندارید.'); return null; }
        $q=$pdo->query("SELECT p.id,p.id_order,p.price FROM payment_report p JOIN sherlock_receipt_files f
            ON f.id_order COLLATE utf8mb4_unicode_ci=p.id_order COLLATE utf8mb4_unicode_ci WHERE p.payment_Status='waiting' AND p.Payment_Method='cart to cart' ORDER BY p.id DESC LIMIT 20");
        $rows=[];
        foreach ($q as $r) $rows[]=[['text'=>'فیش '.$r['id_order'].' • '.number_format((float)$r['price']),
            'callback_data'=>'sd:receipt:'.$r['id']]];
        $rows[]=[['text'=>'بازگشت','callback_data'=>'sd:menu']];
        $send('فیش‌های ثبت‌شده در انتظار تأیید',sherlockDelegateKeyboard($rows));
        return null;
    }
    if (preg_match('/^sd:(receipt|approve):(\d+)$/D',$callback,$m)) {
        if (!$can('payment.approve')) { $send('دسترسی ندارید.'); return null; }
        $q=$pdo->prepare("SELECT p.id_order,p.price,f.file_id FROM payment_report p JOIN sherlock_receipt_files f
            ON f.id_order COLLATE utf8mb4_unicode_ci=p.id_order COLLATE utf8mb4_unicode_ci WHERE p.id=? AND p.payment_Status='waiting' AND p.Payment_Method='cart to cart'");
        $q->execute([$m[2]]); $r=$q->fetch(PDO::FETCH_ASSOC);
        if (!$r || !preg_match('/^[A-Za-z0-9_]{1,48}$/D',$r['id_order'])) { $send('فیش در انتظار یافت نشد.'); return null; }
        $unique=$pdo->prepare("SELECT COUNT(*) FROM payment_report WHERE id_order=?");
        $unique->execute([$r['id_order']]);
        if ((int)$unique->fetchColumn()!==1) { $send('شناسه فیش یکتا نیست؛ با مالک بررسی کنید.'); return null; }
        if ($m[1]==='receipt') {
            $photo=telegram('sendPhoto',['chat_id'=>$id,'photo'=>$r['file_id']]);
            if (empty($photo['ok'])) { $send('نمایش تصویر فیش ممکن نشد.'); return null; }
            $send('مبلغ '.number_format((float)$r['price']).'، پس از بررسی تصویر تأیید کنید.',
                sherlockDelegateKeyboard([[['text'=>'تأیید فیش','callback_data'=>'sd:approve:'.$m[2]]]]));
            return null;
        }
        sherlockDelegateAudit($pdo,$id,'payment.approve',$r['id_order'],'requested');
        return 'Confirm_pay_'.$r['id_order'];
    }
    if ($callback!=='') { $send('درخواست نامعتبر است.'); return null; }
    $q=$pdo->prepare("SELECT * FROM sherlock_delegate_state WHERE admin_id=? AND expires_at>?");
    $q->execute([$id,time()]); $state=$q->fetch(PDO::FETCH_ASSOC);
    if (!$state || !in_array($state['action'],['time','volume'],true) || !$can('service.'.$state['action'])) {
        $send('برای شروع /manage را بفرستید.'); return null;
    }
    $payload=json_decode($state['payload'],true);
    if (($payload['stage']??'')!=='input' || !preg_match('/^(\d{1,10})\s+(\d{1,5})$/D',trim($text),$m)
        || (int)$m[1]<1 || (int)$m[2]<1 || (int)$m[2]>10000
        || ($state['action']==='time' && (int)$m[2]>3650)) {
        $send('شناسه و مقدار معتبر بفرستید. سقف زمان ۳۶۵۰ روز و حجم ۱۰۰۰۰ گیگابایت است.'); return null;
    }
    $token=bin2hex(random_bytes(16));
    sherlockDelegateState($pdo,$id,$state['action'],$token,['stage'=>'confirm','invoice'=>(int)$m[1],'amount'=>(int)$m[2]]);
    $send('افزایش '.($state['action']==='time'?'زمان':'حجم').' فاکتور '.(int)$m[1].' به مقدار '.(int)$m[2].' را تأیید می‌کنید؟',
        sherlockDelegateKeyboard([[['text'=>'تأیید','callback_data'=>'sd:apply:'.$token]]]));
    return null;
}

function sherlockDelegateApply(PDO $pdo, string $id, string $token, $manager): void
{
    $send=static fn($message)=>sendmessage($id,$message,null,'HTML');
    $q=$pdo->prepare("SELECT * FROM sherlock_delegate_state WHERE admin_id=? AND token=? AND expires_at>?");
    $q->execute([$id,$token,time()]); $s=$q->fetch(PDO::FETCH_ASSOC);
    if (!$s || !in_array($s['action'],['time','volume'],true) || !sherlockDelegateCan($pdo,$id,'service.'.$s['action'])) {
        $send('درخواست منقضی یا دسترسی لغو شده است.'); return;
    }
    $p=json_decode($s['payload'],true);
    $amount=(int)($p['amount']??0); $invoice=(int)($p['invoice']??0);
    if (($p['stage']??'')!=='confirm' || $invoice<1 || $amount<1 || $amount>10000 || ($s['action']==='time' && $amount>3650)) return;
    $claim=$pdo->prepare("DELETE FROM sherlock_delegate_state WHERE admin_id=? AND token=? AND expires_at>?");
    $claim->execute([$id,$token,time()]);
    if ($claim->rowCount()!==1) return;
    $lock=$pdo->prepare("SELECT GET_LOCK(?,0)");
    $lock->execute(['sherlock_invoice_'.$invoice]);
    if ((int)$lock->fetchColumn()!==1) { $send('سرویس در حال پردازش است. دوباره شروع کنید.'); return; }
    try {
        $q=$pdo->prepare("SELECT i.username,p.code_panel,p.name_panel FROM invoice i JOIN marzban_panel p
            ON p.name_panel COLLATE utf8mb4_unicode_ci=i.Service_location COLLATE utf8mb4_unicode_ci WHERE i.id_invoice=? AND i.Status='active' LIMIT 1");
        $q->execute([$invoice]); $row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) { $send('سرویس فعال یافت نشد.'); return; }
        $unique=$pdo->prepare("SELECT COUNT(*) FROM invoice WHERE username=?");
        $unique->execute([$row['username']]);
        if ((int)$unique->fetchColumn()!==1) { $send('نام سرویس یکتا نیست؛ با مالک بررسی کنید.'); return; }
        $current=$manager->DataUser($row['name_panel'],$row['username']);
        $field=$s['action']==='time'?'expire':'data_limit';
        if (!isset($current[$field]) || !is_numeric($current[$field]) || (float)$current[$field]<=0) {
            $send('سرویس نامحدود یا اطلاعات پنل نامشخص است.'); return;
        }
        sherlockDelegateAudit($pdo,$id,'service.'.$s['action'],(string)$invoice,'requested '.$amount);
        $result=$s['action']==='time'
            ? $manager->extra_time($row['username'],$row['code_panel'],$amount)
            : $manager->extra_volume($row['username'],$row['code_panel'],$amount);
        $ok=in_array($result['status']??false,[true,'successful'],true);
        sherlockDelegateAudit($pdo,$id,'service.'.$s['action'],(string)$invoice,$ok?'success':'failed or uncertain');
        $send($ok?'تغییر انجام شد.':'نتیجه ناموفق یا نامشخص است. پیش از تکرار پنل را بررسی کنید.');
    } catch (Throwable $e) {
        error_log('Sherlock delegated service operation failed: '.get_class($e));
        $send('نتیجه نامشخص است. پیش از تکرار پنل را بررسی کنید.');
    } finally {
        $pdo->prepare("SELECT RELEASE_LOCK(?)")->execute(['sherlock_invoice_'.$invoice]);
    }
}
