<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../config.php';
require __DIR__.'/../lib/delegates.php';
$db=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if (!str_ends_with($db,'_test') || getenv('SHERLOCK_TEST_DB')!==$db) {
    throw new RuntimeException('Run only against an explicitly selected test database');
}
function verifyDelegate($v,$message) { if (!$v) throw new RuntimeException($message); }
function sendmessage(...$args) {}
function telegram(...$args) { return ['ok'=>true]; }
$id='9999999999999999';
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO admin(id_admin,username,password,rule) VALUES(?,?,?,'delegate')")
        ->execute([$id,'test_delegate_010',password_hash('test-only',PASSWORD_DEFAULT)]);
    $pdo->prepare("INSERT INTO sherlock_delegates(admin_id,permissions) VALUES(?,?)")
        ->execute([$id,json_encode(['payment.approve'])]);
    verifyDelegate(sherlockIsDelegate($pdo,$id),'Delegate role');
    verifyDelegate(sherlockDelegateCan($pdo,$id,'payment.approve'),'Payment permission');
    verifyDelegate(!sherlockDelegateCan($pdo,$id,'service.time'),'Time denied');
    verifyDelegate(!sherlockDelegateCan($pdo,$id,'unknown'),'Unknown permission denied');
    sherlockDelegateHandle($pdo,$id,'sd:time','','test',null);
    $q=$pdo->prepare("SELECT COUNT(*) FROM sherlock_delegate_state WHERE admin_id=?");
    $q->execute([$id]); verifyDelegate((int)$q->fetchColumn()===0,'Denied action created state');
    $pdo->prepare("UPDATE sherlock_delegates SET permissions=? WHERE admin_id=?")
        ->execute([json_encode(['service.time']),$id]);
    verifyDelegate(!sherlockDelegateCan($pdo,$id,'payment.approve'),'Revocation');
    sherlockDelegateHandle($pdo,$id,'sd:time','','test',null);
    $q->execute([$id]); verifyDelegate((int)$q->fetchColumn()===1,'Allowed action created state');
    echo "Delegate database tests passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
