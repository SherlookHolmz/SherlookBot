<?php

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/function.php';
require_once dirname(__DIR__) . '/panel_sales.php';
require_once dirname(__DIR__) . '/botapi.php';

$stmt = $pdo->prepare("SELECT id_order, user_id, panel_username FROM sherlock_panel_orders WHERE status = 'fulfilled' AND expires_at IS NOT NULL AND expires_at <= ? ORDER BY expires_at LIMIT 25");
$stmt->execute([time()]);
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $order) {
    $claim = $pdo->prepare("UPDATE sherlock_panel_orders SET status = 'expiry_pending' WHERE id_order = ? AND status = 'fulfilled'");
    $claim->execute([$order['id_order']]);
    if ($claim->rowCount() !== 1) continue;
    try {
        sherlockPasarGuardDisableAdmin((string) $order['panel_username']);
        $pdo->prepare("UPDATE sherlock_panel_orders SET status = 'expired' WHERE id_order = ? AND status = 'expiry_pending'")->execute([$order['id_order']]);
        sendmessage($order['user_id'], 'اعتبار ادمین پنل شما منقضی شد و دسترسی آن غیرفعال شد.', null, 'HTML');
    } catch (Throwable $e) {
        $pdo->prepare("UPDATE sherlock_panel_orders SET status = 'fulfilled' WHERE id_order = ? AND status = 'expiry_pending'")->execute([$order['id_order']]);
        error_log('Panel admin expiry failed for order ' . $order['id_order'] . ': ' . $e->getMessage());
    }
}
