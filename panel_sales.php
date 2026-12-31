<?php

/** Pricing helpers and API adapter for PasarGuard administrator panel sales. */
function sherlockPanelQuote(int $gigabytes, int $duration, string $billing, array $groupNames = []): int
{
    if ($gigabytes < 1 || $duration < 1 || !in_array($billing, ['hourly', 'monthly'], true)) {
        throw new InvalidArgumentException('Invalid panel package.');
    }

    $groupNames = array_values(array_unique(array_map(static function ($name): string {
        $name = mb_strtolower(trim((string) $name));
        return $name === 'وایرگارد' ? 'iranwg' : $name;
    }, $groupNames)));
    if (!$groupNames) $groupNames = ['iranwg'];
    $wgGb = max(1, (int) config_get('shop', $billing === 'monthly' ? 'panel_sale_monthly_gb_rate' : 'panel_sale_hourly_gb_rate', $billing === 'monthly' ? 1900 : 3800));
    $wgTime = max(1, (int) config_get('shop', $billing === 'monthly' ? 'panel_sale_monthly_day_rate' : 'panel_sale_hourly_rate', $billing === 'monthly' ? 890 : 75));
    $turkeyMonthlyGb = max(1, (int) config_get('shop', 'panel_sale_turkey_monthly_gb_rate', '1100'));
    $turkeyMonthlyDay = max(1, (int) config_get('shop', 'panel_sale_turkey_monthly_day_rate', '500'));
    $turkeyGb = $billing === 'monthly' ? $turkeyMonthlyGb : $turkeyMonthlyGb * 2;
    $turkeyTime = $billing === 'monthly' ? $turkeyMonthlyDay : (int) ceil($turkeyMonthlyDay / 12);
    $totalGb = 0;
    $totalTime = 0;
    foreach ($groupNames as $name) {
        if ($name === 'ترکیه') {
            $totalGb += $turkeyGb;
            $totalTime += $turkeyTime;
        } elseif ($name === 'تانل') {
            $totalGb += (int) ceil($wgGb * 0.8);
            $totalTime += (int) ceil($wgTime * 0.8);
        } else {
            $totalGb += $wgGb;
            $totalTime += $wgTime;
        }
    }
    $markupPercent = max(0, min(500, (int) config_get('shop', 'panel_sale_combo_markup_percent', '20')));
    $markup = 1 + (($markupPercent / 100) * max(0, count($groupNames) - 1));
    return (int) ceil((($gigabytes * $totalGb) + ($duration * $totalTime)) * $markup);
}

function sherlockPanelGroupLabel(string $name): string
{
    return mb_strtolower(trim($name)) === 'iranwg' ? 'وایرگارد' : $name;
}

function sherlockPasarGuardRequest(string $method, string $path, ?array $payload = null): array
{
    $base = rtrim((string) config_get('shop', 'panel_sale_api_url', ''), '/');
    $key = trim((string) config_get('shop', 'panel_sale_api_key', ''));
    if ($base === '' || $key === '') {
        throw new RuntimeException('PasarGuard API settings are incomplete.');
    }
    $url = $base . '/api/' . ltrim($path, '/');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'X-Api-Key: ' . $key],
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($body === false || $status < 200 || $status >= 300) {
        error_log('PasarGuard API request failed: ' . $method . ' ' . $path . ' HTTP ' . $status . ' ' . $error);
        throw new RuntimeException('PasarGuard request failed.');
    }
    $decoded = json_decode((string) $body, true);
    return is_array($decoded) ? $decoded : [];
}

function sherlockPasarGuardPanelAddress(): string
{
    $base = rtrim(trim((string) config_get('shop', 'panel_sale_api_url', '')), '/');
    if (preg_match('~/api$~i', $base)) $base = substr($base, 0, -4);
    $parts = parse_url($base);
    if (!filter_var($base, FILTER_VALIDATE_URL) || !is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
        return '';
    }
    return preg_match('~/dashboard$~i', $base) ? $base : $base . '/dashboard';
}

function sherlockPasarGuardCreateAdmin(string $username, string $password, int $trafficBytes, int $roleId): array
{
    return sherlockPasarGuardRequest('POST', 'admin', [
        'username' => $username,
        'password' => $password,
        'role_id' => $roleId,
        'data_limit' => $trafficBytes,
        'is_disabled' => false,
    ]);
}

function sherlockPasarGuardGroups(): array
{
    $response = sherlockPasarGuardRequest('GET', 'groups');
    $groups = $response['groups'] ?? $response['items'] ?? $response;
    if (!is_array($groups)) return [];
    return array_values(array_filter($groups, static fn($group) => is_array($group) && isset($group['id'], $group['name'])));
}

function sherlockPasarGuardBuyerRoleId(array $groupIds): int
{
    $groupIds = array_values(array_unique(array_map('intval', $groupIds)));
    if (!$groupIds) throw new InvalidArgumentException('Choose at least one allowed group.');
    sort($groupIds, SORT_NUMERIC);
    $roleMap = json_decode((string) config_get('shop', 'panel_sale_role_map', '{}'), true);
    $id = is_array($roleMap) ? (int) ($roleMap[implode(',', $groupIds)] ?? 0) : 0;
    if ($id < 1) throw new RuntimeException('No restricted PasarGuard role is configured for this group combination.');
    return $id;
}

function sherlockPasarGuardDisableAdmin(string $username): void
{
    sherlockPasarGuardRequest('PUT', 'admin/' . rawurlencode($username), ['status' => 'disabled']);
}

function sherlockPanelPasswordEncrypt(string $password): string
{
    $master = (string) config_get('setting', 'webhook_secret', '');
    if (strlen($master) < 32) throw new RuntimeException('Bot encryption secret is unavailable.');
    $key = hash('sha256', $master . '|panel-sales-passwords', true);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($password, $nonce, $key));
}

function sherlockPanelPasswordDecrypt(string $ciphertext): string
{
    $raw = base64_decode($ciphertext, true);
    $master = (string) config_get('setting', 'webhook_secret', '');
    if (strlen($master) < 32) throw new RuntimeException('Bot encryption secret is unavailable.');
    $key = hash('sha256', $master . '|panel-sales-passwords', true);
    if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('Invalid panel order credentials.');
    $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);
    if ($plain === false) throw new RuntimeException('Could not decrypt panel order credentials.');
    return $plain;
}

function sherlockPanelDraftGet(PDO $pdo, string $userId): array
{
    $q = $pdo->prepare('SELECT payload FROM sherlock_panel_drafts WHERE user_id = ?');
    $q->execute([$userId]);
    $draft = json_decode((string) $q->fetchColumn(), true);
    return is_array($draft) ? $draft : [];
}

function sherlockPanelDraftSave(PDO $pdo, string $userId, array $draft): void
{
    $q = $pdo->prepare('INSERT INTO sherlock_panel_drafts (user_id,payload) VALUES (?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)');
    $q->execute([$userId, json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}

function sherlockPanelAccessApproved(PDO $pdo, string $userId): bool
{
    $q = $pdo->prepare("SELECT 1 FROM sherlock_panel_access_requests WHERE user_id = ? AND status = 'approved' ORDER BY decided_at DESC LIMIT 1");
    $q->execute([$userId]);
    return (bool) $q->fetchColumn();
}

function sherlockPanelAccessPending(PDO $pdo, string $userId): bool
{
    $q = $pdo->prepare("SELECT 1 FROM sherlock_panel_access_requests WHERE user_id = ? AND status = 'pending' LIMIT 1");
    $q->execute([$userId]);
    return (bool) $q->fetchColumn();
}

function sherlockPanelStartPurchase(PDO $pdo, string $userId, $keyboard): void
{
    sherlockPanelDraftSave($pdo, $userId, []);
    sendmessage($userId, 'نوع اعتبار پنل را انتخاب کن:', json_encode(['inline_keyboard' => [[['text' => 'ساعتی', 'callback_data' => 'panel_bill_hourly'], ['text' => 'ماهانه', 'callback_data' => 'panel_bill_monthly']], [['text' => 'بازگشت', 'callback_data' => 'backuser']]]], JSON_UNESCAPED_UNICODE), 'HTML');
    step('panel_billing', $userId);
}

function sherlockPanelAllowedGroups(array $groups): array
{
    $allowed = ['ترکیه', 'تانل', 'iranwg'];
    return array_values(array_filter($groups, static function ($group) use ($allowed): bool {
        if (!is_array($group) || !isset($group['id'], $group['name'])) return false;
        return in_array(mb_strtolower(trim((string) $group['name'])), $allowed, true);
    }));
}

function sherlockPanelNotifyApprovers(PDO $pdo, string $requestId, string $userId, string $username, string $note): int
{
    $admins = $pdo->query("SELECT id_admin FROM admin WHERE rule = 'administrator'")->fetchAll(PDO::FETCH_COLUMN);
    $markup = json_encode(['inline_keyboard' => [[
        ['text' => 'تأیید درخواست', 'callback_data' => 'panel_access_approve_' . $requestId],
        ['text' => 'رد درخواست', 'callback_data' => 'panel_access_reject_' . $requestId],
    ]]], JSON_UNESCAPED_UNICODE);
    $text = "درخواست دسترسی خرید پنل\nشناسه تلگرام: <code>" . htmlspecialchars($userId, ENT_QUOTES, 'UTF-8') . '</code>';
    if ($username !== '') $text .= "\nنام کاربری: @" . htmlspecialchars(ltrim($username, '@'), ENT_QUOTES, 'UTF-8');
    $text .= "\nتوضیح کاربر:\n<blockquote>" . htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</blockquote>';
    $sent = 0;
    foreach ($admins as $adminId) {
        try {
            $response = sendmessage((string) $adminId, $text, $markup, 'HTML');
            if (is_array($response) && !empty($response['ok'])) $sent++;
        } catch (Throwable $e) {
            error_log('Panel access request notification failed: ' . $e->getMessage());
        }
    }
    return $sent;
}

function sherlockPanelRetryPaidOrder(PDO $pdo, string $userId, $keyboard): bool
{
    $q = $pdo->prepare("SELECT o.payment_order_id FROM sherlock_panel_orders o JOIN payment_report p ON p.id_order = o.payment_order_id WHERE o.user_id = ? AND o.status = 'unpaid' AND p.payment_Status = 'paid' ORDER BY o.created_at DESC LIMIT 1");
    $q->execute([$userId]);
    $paymentId = $q->fetchColumn();
    if (!$paymentId) {
        sendmessage($userId, 'سفارش پرداخت‌شده‌ای برای پیگیری پیدا نشد.', $keyboard, 'HTML');
        return true;
    }
    DirectPayment((string) $paymentId);
    return true;
}

function sherlockHandlePanelSale(PDO $pdo, string $userId, string $text, string $callback, array $user, $keyboard): bool
{
    if (isset($GLOBALS['Chat_type']) && $GLOBALS['Chat_type'] !== 'private') return false;
    $step = (string) ($user['step'] ?? 'home');
    if ($callback === 'my_panels' || $text === 'پنل‌های من') {
        if (!sherlockPanelAccessApproved($pdo, $userId)) {
            sendmessage($userId, 'بخش پنل‌های من فقط پس از تأیید درخواست خرید پنل در دسترس است.', $keyboard, 'HTML');
            return true;
        }
        $stmt = $pdo->prepare("SELECT panel_username, encrypted_password, group_ids, quota_gb, expires_at FROM sherlock_panel_orders WHERE user_id = ? AND status = 'fulfilled' ORDER BY fulfilled_at DESC LIMIT 10");
        $stmt->execute([$userId]);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$orders) {
            sendmessage($userId, 'هنوز پنل ساخته‌شده‌ای برای حسابت ثبت نشده است.', $keyboard, 'HTML');
            return true;
        }
        $panelAddress = sherlockPasarGuardPanelAddress();
        $message = "پنل‌های ساخته‌شدهٔ تو:\n";
        foreach ($orders as $order) {
            $groups = json_decode((string) $order['group_ids'], true);
            $groupNames = [];
            try {
                foreach (sherlockPanelAllowedGroups(sherlockPasarGuardGroups()) as $group) {
                    if (in_array((int) $group['id'], array_map('intval', (array) $groups), true)) $groupNames[] = sherlockPanelGroupLabel((string) $group['name']);
                }
            } catch (Throwable $e) {
                error_log('Panel list group lookup failed: ' . $e->getMessage());
            }
            $password = sherlockPanelPasswordDecrypt((string) $order['encrypted_password']);
            $message .= "\nنام کاربری: <code>" . htmlspecialchars((string) $order['panel_username'], ENT_QUOTES, 'UTF-8') . "</code>"
                . "\nرمز: <code>" . htmlspecialchars($password, ENT_QUOTES, 'UTF-8') . "</code>"
                . "\nگروه‌ها: " . htmlspecialchars(implode('، ', $groupNames), ENT_QUOTES, 'UTF-8')
                . "\nحجم: " . number_format((int) $order['quota_gb']) . ' GB';
            if (!empty($order['expires_at'])) $message .= "\nانقضا: " . date('Y-m-d H:i', (int) $order['expires_at']);
            if ($panelAddress !== '') $message .= "\n<a href=\"" . htmlspecialchars($panelAddress, ENT_QUOTES, 'UTF-8') . "\">ورود به پنل</a>";
            $message .= "\n──────────\n";
        }
        sendmessage($userId, $message, $keyboard, 'HTML');
        return true;
    }
    if ($callback === 'buy_panel' || $text === 'خرید پنل') {
        if (config_get('shop', 'panel_sale_enabled', '0') !== '1') {
            sendmessage($userId, 'خرید پنل فعلاً فعال نیست.', $keyboard, 'HTML');
            return true;
        }
        if (sherlockPanelAccessApproved($pdo, $userId)) {
            sherlockPanelStartPurchase($pdo, $userId, $keyboard);
            return true;
        }
        if (sherlockPanelAccessPending($pdo, $userId)) {
            sendmessage($userId, 'درخواست قبلی خرید پنل هنوز در انتظار بررسی است. پس از تصمیم مدیر به تو پیام می‌دهیم.', $keyboard, 'HTML');
            return true;
        }
        sendmessage($userId, 'برای درخواست اجازه خرید پنل، توضیح بده چه استفاده‌ای از پنل داری. این توضیح برای مدیران ارسال می‌شود:', $keyboard, 'HTML');
        step('panel_request_note', $userId);
        return true;
    }
    if (!preg_match('/^panel_access_(approve|reject)_[a-f0-9]{32}$/D', $callback)
        && in_array($step, ['panel_billing', 'panel_groups', 'panel_quota', 'panel_duration', 'panel_username', 'panel_password', 'get_step_payment_panel'], true)
        && !sherlockPanelAccessApproved($pdo, $userId)) {
        sendmessage($userId, 'برای ادامه خرید پنل ابتدا باید درخواست دسترسی‌ات تأیید شود.', $keyboard, 'HTML');
        step('home', $userId);
        return true;
    }
    if ($step === 'panel_request_note' && $callback === '') {
        $note = trim($text);
        if (mb_strlen($note) < 8 || mb_strlen($note) > 1000) {
            sendmessage($userId, 'توضیحت باید بین ۸ تا ۱۰۰۰ نویسه باشد.', null, 'HTML');
            return true;
        }
        $requestId = bin2hex(random_bytes(16));
        $stmt = $pdo->prepare("INSERT INTO sherlock_panel_access_requests (id_request,user_id,user_note,status) VALUES (?,?,?,'pending')");
        $stmt->execute([$requestId, $userId, $note]);
        $sent = sherlockPanelNotifyApprovers($pdo, $requestId, $userId, (string) ($user['username'] ?? ''), $note);
        update('user', 'Processing_value_one', $requestId, 'id', $userId);
        step('panel_request_pending', $userId);
        sendmessage($userId, $sent > 0 ? 'درخواستت همراه شناسه تلگرامت برای مدیران ارسال شد. بعد از بررسی، نتیجه و توضیح مدیر را همین‌جا می‌گیری.' : 'درخواست ثبت شد، اما پیام به مدیران نرسید. مدیران ربات باید بررسی کنند.', $keyboard, 'HTML');
        return true;
    }
    if (preg_match('/^panel_access_(approve|reject)_([a-f0-9]{32})$/D', $callback, $m)) {
        $admin = $pdo->prepare("SELECT rule FROM admin WHERE id_admin = ? LIMIT 1");
        $admin->execute([$userId]);
        if ($admin->fetchColumn() !== 'administrator') {
            sendmessage($userId, 'این درخواست فقط توسط مدیر اصلی قابل بررسی است.', null, 'HTML');
            return true;
        }
        $request = $pdo->prepare("SELECT id_request FROM sherlock_panel_access_requests WHERE id_request = ? AND status = 'pending'");
        $request->execute([$m[2]]);
        if (!$request->fetchColumn()) {
            sendmessage($userId, 'این درخواست قبلاً بررسی شده یا پیدا نشد.', null, 'HTML');
            return true;
        }
        update('user', 'Processing_value_one', $m[2], 'id', $userId);
        update('user', 'Processing_value_tow', $m[1], 'id', $userId);
        step('panel_access_reason', $userId);
        sendmessage($userId, $m[1] === 'approve' ? 'توضیحی که همراه تأیید برای کاربر فرستاده شود را بنویس:' : 'دلیل رد درخواست را برای کاربر بنویس:', null, 'HTML');
        return true;
    }
    if ($step === 'panel_access_reason') {
        $admin = $pdo->prepare("SELECT rule FROM admin WHERE id_admin = ? LIMIT 1");
        $admin->execute([$userId]);
        $decision = (string) ($user['Processing_value_tow'] ?? '');
        $requestId = (string) ($user['Processing_value_one'] ?? '');
        $note = trim($text);
        if ($admin->fetchColumn() !== 'administrator' || !in_array($decision, ['approve', 'reject'], true) || !preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
            step('home', $userId);
            return true;
        }
        if (mb_strlen($note) < 3 || mb_strlen($note) > 1000) {
            sendmessage($userId, 'توضیح باید بین ۳ تا ۱۰۰۰ نویسه باشد.', null, 'HTML');
            return true;
        }
        $status = $decision === 'approve' ? 'approved' : 'rejected';
        $q = $pdo->prepare("UPDATE sherlock_panel_access_requests SET status = ?, admin_id = ?, admin_note = ?, decided_at = NOW() WHERE id_request = ? AND status = 'pending'");
        $q->execute([$status, $userId, $note, $requestId]);
        step('home', $userId);
        if ($q->rowCount() !== 1) {
            sendmessage($userId, 'این درخواست قبلاً توسط مدیر دیگری بررسی شده است.', null, 'HTML');
            return true;
        }
        $request = $pdo->prepare('SELECT user_id, user_note FROM sherlock_panel_access_requests WHERE id_request = ?');
        $request->execute([$requestId]);
        $buyer = $request->fetch(PDO::FETCH_ASSOC);
        $decisionText = $status === 'approved' ? 'تأیید شد' : 'رد شد';
        $buyerText = "درخواست خرید پنل $decisionText.\nتوضیح تو: <blockquote>" . htmlspecialchars((string) $buyer['user_note'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</blockquote>\nتوضیح مدیر: <blockquote>" . htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</blockquote>';
        if ($status === 'approved') {
            $markup = json_encode(['inline_keyboard' => [
                [['text' => 'دریافت سفارش پرداخت‌شده', 'callback_data' => 'panel_retry_paid']],
                [['text' => 'ادامه خرید پنل', 'callback_data' => 'panel_request_continue']],
            ]], JSON_UNESCAPED_UNICODE);
            sendmessage((string) $buyer['user_id'], $buyerText, $markup, 'HTML');
        } else {
            sendmessage((string) $buyer['user_id'], $buyerText, $keyboard, 'HTML');
        }
        sendmessage($userId, 'تصمیم و توضیحت برای کاربر ارسال شد.', null, 'HTML');
        return true;
    }
    if ($callback === 'panel_request_continue') {
        if (!sherlockPanelAccessApproved($pdo, $userId)) {
            sendmessage($userId, 'اجازه خرید پنل برای حسابت ثبت نشده است.', $keyboard, 'HTML');
            return true;
        }
        sherlockPanelStartPurchase($pdo, $userId, $keyboard);
        return true;
    }
    if ($callback === 'panel_retry_paid') {
        if (!sherlockPanelAccessApproved($pdo, $userId)) {
            sendmessage($userId, 'اجازه خرید پنل برای حسابت ثبت نشده است.', $keyboard, 'HTML');
            return true;
        }
        return sherlockPanelRetryPaidOrder($pdo, $userId, $keyboard);
    }
    if ($callback === 'panel_pay_wallet') {
        if (!sherlockPanelAccessApproved($pdo, $userId)) {
            sendmessage($userId, 'ابتدا باید درخواست اجازه خرید پنل تأیید شود.', $keyboard, 'HTML');
            return true;
        }
        $orderId = (string) ($user['Processing_value_one'] ?? '');
        $q = $pdo->prepare("SELECT * FROM sherlock_panel_orders WHERE id_order = ? AND user_id = ? AND status = 'unpaid'");
        $q->execute([$orderId, $userId]); $order = $q->fetch(PDO::FETCH_ASSOC);
        if (!$order) { sendmessage($userId, 'سفارش پیدا نشد یا منقضی شده؛ دوباره شروع کن.', $keyboard, 'HTML'); step('home', $userId); return true; }
        if (!empty($order['payment_order_id'])) {
            $existingPayment = $pdo->prepare('SELECT payment_Status FROM payment_report WHERE id_order = ? LIMIT 1');
            $existingPayment->execute([$order['payment_order_id']]);
            if (strtolower((string) $existingPayment->fetchColumn()) === 'paid') DirectPayment((string) $order['payment_order_id']);
            else sendmessage($userId, 'این سفارش قبلاً برای پرداخت ثبت شده؛ پرداخت تکراری انجام نشد.', $keyboard, 'HTML');
            return true;
        }
        $paymentId = bin2hex(random_bytes(10));
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT id_order, amount, status FROM sherlock_panel_orders WHERE id_order = ? AND user_id = ? FOR UPDATE");
            $lock->execute([$orderId, $userId]);
            $lockedOrder = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$lockedOrder || $lockedOrder['status'] !== 'unpaid') throw new RuntimeException('order_not_payable');
            $freshStmt = $pdo->prepare('SELECT * FROM user WHERE id = ? FOR UPDATE');
            $freshStmt->execute([$userId]);
            $freshUser = $freshStmt->fetch(PDO::FETCH_ASSOC);
            if (!$freshUser || (int) $freshUser['Balance'] < (int) $lockedOrder['amount']) throw new RuntimeException('insufficient_balance');
            if (!deductBalance($freshUser, (int) $lockedOrder['amount'])) throw new RuntimeException('wallet_debit_failed');
            // claimPaymentPaid() is the idempotency gate for all payment methods.
            // Insert unpaid so the wallet path claims and fulfils exactly once.
            $pdo->prepare("INSERT INTO payment_report (id_user,id_order,time,price,payment_Status,Payment_Method) VALUES (?,?,?,?, 'Unpaid','wallet')")->execute([$userId, $paymentId, date('Y/m/d H:i:s'), $lockedOrder['amount']]);
            $link = $pdo->prepare("UPDATE sherlock_panel_orders SET payment_order_id = ? WHERE id_order = ? AND status = 'unpaid' AND payment_order_id IS NULL");
            $link->execute([$paymentId, $orderId]);
            if ($link->rowCount() !== 1) throw new RuntimeException('order_link_failed');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = $e->getMessage() === 'insufficient_balance' ? 'موجودی کیف پول کافی نیست.' : 'پرداخت کیف پول انجام نشد؛ مبلغی کم نشده است. دوباره تلاش کن.';
            sendmessage($userId, $message, $keyboard, 'HTML');
            return true;
        }
        if (claimPaymentPaid($paymentId)) DirectPayment($paymentId);
        return true;
    }
    if ($step === 'panel_billing' && in_array($callback, ['panel_bill_hourly', 'panel_bill_monthly'], true)) {
        $draft = ['billing' => $callback === 'panel_bill_hourly' ? 'hourly' : 'monthly', 'groups' => []];
        sherlockPanelDraftSave($pdo, $userId, $draft);
        try { $groups = sherlockPanelAllowedGroups(sherlockPasarGuardGroups()); } catch (Throwable $e) { error_log('Panel group lookup failed: ' . $e->getMessage()); $groups = []; }
        if (!$groups) { sendmessage($userId, 'فهرست گروه‌های پنل دریافت نشد؛ تنظیم API را بررسی کن.', $keyboard, 'HTML'); step('home', $userId); return true; }
        $rows = [];
        foreach ($groups as $g) $rows[] = [['text' => sherlockPanelGroupLabel((string) $g['name']) . ' (انتخاب)', 'callback_data' => 'panel_group_' . (int) $g['id']]];
        $rows[] = [['text' => 'ادامه', 'callback_data' => 'panel_groups_done'], ['text' => 'بازگشت', 'callback_data' => 'backuser']];
        sendmessage($userId, 'گروه‌های موردنظر را یکی‌یکی انتخاب کن. فقط همین گروه‌ها در نقش ادمین خریده‌شده مجاز خواهند بود:', json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE), 'HTML');
        step('panel_groups', $userId);
        return true;
    }
    if ($step === 'panel_groups' && preg_match('/^panel_group_(\d+)$/D', $callback, $m)) {
        $draft = sherlockPanelDraftGet($pdo, $userId);
        $id = (int) $m[1]; $groups = array_map('intval', $draft['groups'] ?? []);
        try { $catalog = sherlockPanelAllowedGroups(sherlockPasarGuardGroups()); } catch (Throwable $e) { $catalog = []; }
        $validIds = array_map(static fn($g) => (int) $g['id'], $catalog);
        if (!in_array($id, $validIds, true)) { sendmessage($userId, 'این گروه در فهرست مجاز نیست.', null, 'HTML'); return true; }
        if (in_array($id, $groups, true)) $groups = array_values(array_diff($groups, [$id])); else $groups[] = $id;
        $draft['groups'] = $groups;
        $draft['group_names'] = array_values(array_map(static fn($g) => (string) $g['name'], array_filter($catalog, static fn($g) => in_array((int) $g['id'], $groups, true))));
        sherlockPanelDraftSave($pdo, $userId, $draft);
        sendmessage($userId, 'تعداد گروه‌های انتخاب‌شده: ' . count($groups) . '. برای برداشتن انتخاب، دوباره همان دکمه را بزن؛ برای ادامه «ادامه» را انتخاب کن.', null, 'HTML');
        return true;
    }
    if ($step === 'panel_groups' && $callback === 'panel_groups_done') {
        $draft = sherlockPanelDraftGet($pdo, $userId);
        if (empty($draft['groups'])) { sendmessage($userId, 'حداقل یک گروه انتخاب کن.', null, 'HTML'); return true; }
        try {
            sherlockPasarGuardBuyerRoleId((array) $draft['groups']);
        } catch (Throwable $e) {
            error_log('Panel sale role mapping is incomplete: ' . $e->getMessage());
            sendmessage($userId, 'این ترکیب گروه فعلاً برای ساخت پنل آماده نیست؛ مدیر را مطلع کن.', $keyboard, 'HTML');
            step('home', $userId);
            return true;
        }
        sendmessage($userId, 'حجم پنل را به گیگابایت وارد کن (۱ تا ۱۰۰۰۰):', null, 'HTML'); step('panel_quota', $userId); return true;
    }
    if ($step === 'panel_quota') {
        if (!ctype_digit(trim($text)) || (int) $text < 1 || (int) $text > 10000) { sendmessage($userId, 'حجم باید عددی بین ۱ تا ۱۰۰۰۰ گیگابایت باشد.', null, 'HTML'); return true; }
        $draft = sherlockPanelDraftGet($pdo, $userId); $draft['quota_gb'] = (int) $text; sherlockPanelDraftSave($pdo, $userId, $draft);
        sendmessage($userId, $draft['billing'] === 'monthly' ? 'مدت را به تعداد روز وارد کن (۱ تا ۳۶۵):' : 'مدت را به تعداد ساعت وارد کن (۱ تا ۸۷۶۰):', null, 'HTML'); step('panel_duration', $userId); return true;
    }
    if ($step === 'panel_duration') {
        $draft = sherlockPanelDraftGet($pdo, $userId); $max = $draft['billing'] === 'monthly' ? 365 : 8760;
        if (!ctype_digit(trim($text)) || (int) $text < 1 || (int) $text > $max) { sendmessage($userId, "مدت باید عددی بین ۱ تا $max باشد.", null, 'HTML'); return true; }
        $draft['duration'] = (int) $text; sherlockPanelDraftSave($pdo, $userId, $draft);
        sendmessage($userId, 'نام کاربری ادمین را بفرست (۳ تا ۳۲ حرف انگلیسی، عدد یا _):', null, 'HTML'); step('panel_username', $userId); return true;
    }
    if ($step === 'panel_username') {
        if (!preg_match('/^[A-Za-z0-9_]{3,32}$/D', trim($text))) { sendmessage($userId, 'نام کاربری معتبر نیست.', null, 'HTML'); return true; }
        $draft = sherlockPanelDraftGet($pdo, $userId); $draft['username'] = trim($text); sherlockPanelDraftSave($pdo, $userId, $draft);
        sendmessage($userId, 'رمز امن انتخاب کن (حداقل ۱۲ نویسه، حروف بزرگ و کوچک و عدد):', null, 'HTML'); step('panel_password', $userId); return true;
    }
    if ($step === 'panel_password') {
        if (strlen($text) < 12 || !preg_match('/[A-Z]/', $text) || !preg_match('/[a-z]/', $text) || !preg_match('/\d/', $text) || !preg_match('/[^A-Za-z0-9]/', $text)) { sendmessage($userId, 'رمز باید حداقل ۱۲ نویسه و شامل حرف بزرگ، حرف کوچک، عدد و نماد باشد.', null, 'HTML'); return true; }
        $draft = sherlockPanelDraftGet($pdo, $userId); $draft['password'] = sherlockPanelPasswordEncrypt($text); sherlockPanelDraftSave($pdo, $userId, $draft);
        $price = sherlockPanelQuote((int) $draft['quota_gb'], (int) $draft['duration'], (string) $draft['billing'], (array) ($draft['group_names'] ?? []));
        $draft['price'] = $price; sherlockPanelDraftSave($pdo, $userId, $draft);
        $orderId = bin2hex(random_bytes(10));
        $pdo->prepare("INSERT INTO sherlock_panel_orders (id_order,user_id,panel_username,encrypted_password,billing,group_ids,group_names,quota_gb,duration,amount,status) VALUES (?,?,?,?,?,?,?,?,?,?,'unpaid')")
            ->execute([$orderId, $userId, $draft['username'], $draft['password'], $draft['billing'], json_encode($draft['groups']), json_encode($draft['group_names'] ?? [], JSON_UNESCAPED_UNICODE), $draft['quota_gb'], $draft['duration'], $price]);
        update('user', 'Processing_value_one', $orderId, 'id', $userId); update('user', 'Processing_value', $price, 'id', $userId);
        step('get_step_payment_panel', $userId);
        $pay = json_decode(json_encode($GLOBALS['step_payment'] ?? ['inline_keyboard'=>[]]), true);
        if (!isset($pay['inline_keyboard'])) $pay = ['inline_keyboard'=>[]];
        array_unshift($pay['inline_keyboard'], [['text' => 'پرداخت از کیف پول', 'callback_data' => 'panel_pay_wallet']]);
        sendmessage($userId, 'هزینه: ' . number_format($price) . ' تومان. روش پرداخت را انتخاب کن.', json_encode($pay, JSON_UNESCAPED_UNICODE), 'HTML');
        return true;
    }
    return false;
}

