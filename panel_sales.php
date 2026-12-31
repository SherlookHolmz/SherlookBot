<?php

/** Pricing helpers and API adapter for PasarGuard administrator panel sales. */
function sherlockPanelQuote(int $gigabytes, int $duration, string $billing): int
{
    if ($gigabytes < 1 || $duration < 1 || !in_array($billing, ['hourly', 'monthly'], true)) {
        throw new InvalidArgumentException('Invalid panel package.');
    }

    $gbRate = (int) config_get('shop', $billing === 'monthly' ? 'panel_sale_monthly_gb_rate' : 'panel_sale_hourly_gb_rate', $billing === 'monthly' ? 1900 : 3800);
    $timeRate = (int) config_get('shop', $billing === 'monthly' ? 'panel_sale_monthly_day_rate' : 'panel_sale_hourly_rate', $billing === 'monthly' ? 890 : 75);
    return ($gigabytes * $gbRate) + ($duration * $timeRate);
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

function sherlockPasarGuardCreateBuyerRole(string $name, array $groupIds): int
{
    $groupIds = array_values(array_unique(array_map('intval', $groupIds)));
    if (!$groupIds) throw new InvalidArgumentException('Choose at least one allowed group.');
    $role = sherlockPasarGuardRequest('POST', 'admin-role', [
        'name' => $name,
        'permissions' => [
            'users' => [
                'read' => ['scope' => 1],
                'read_simple' => ['scope' => 1],
                'create' => true,
                'update' => ['scope' => 1],
                'delete' => ['scope' => 1],
            ],
        ],
        'limits' => ['max_users' => 50],
        'access' => ['require_template' => false, 'allowed_group_ids' => $groupIds],
        'features' => ['can_use_reset_strategy' => false, 'can_use_next_plan' => false],
    ]);
    $id = (int) ($role['id'] ?? 0);
    if ($id < 1) throw new RuntimeException('PasarGuard did not return a role ID.');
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

function sherlockHandlePanelSale(PDO $pdo, string $userId, string $text, string $callback, array $user, $keyboard): bool
{
    $step = (string) ($user['step'] ?? 'home');
    if ($callback === 'buy_panel' || $text === 'خرید پنل') {
        if (config_get('shop', 'panel_sale_enabled', '0') !== '1') {
            sendmessage($userId, 'خرید پنل فعلاً فعال نیست.', $keyboard, 'HTML');
            return true;
        }
        sherlockPanelDraftSave($pdo, $userId, []);
        sendmessage($userId, 'نوع اعتبار پنل را انتخاب کن:', json_encode(['inline_keyboard' => [[['text' => 'ساعتی', 'callback_data' => 'panel_bill_hourly'], ['text' => 'ماهانه', 'callback_data' => 'panel_bill_monthly']], [['text' => 'بازگشت', 'callback_data' => 'backuser']]]], JSON_UNESCAPED_UNICODE), 'HTML');
        step('panel_billing', $userId);
        return true;
    }
    if ($callback === 'panel_pay_wallet') {
        $orderId = (string) ($user['Processing_value_one'] ?? '');
        $q = $pdo->prepare("SELECT * FROM sherlock_panel_orders WHERE id_order = ? AND user_id = ? AND status = 'unpaid'");
        $q->execute([$orderId, $userId]); $order = $q->fetch(PDO::FETCH_ASSOC);
        if (!$order) { sendmessage($userId, 'سفارش پیدا نشد یا منقضی شده؛ دوباره شروع کن.', $keyboard, 'HTML'); step('home', $userId); return true; }
        $freshUser = select('user', '*', 'id', $userId, 'select');
        if (!$freshUser || (int) $freshUser['Balance'] < (int) $order['amount']) { sendmessage($userId, 'موجودی کیف پول کافی نیست.', $keyboard, 'HTML'); return true; }
        if (!deductBalance($freshUser, (int) $order['amount'])) { sendmessage($userId, 'برداشت از کیف پول انجام نشد؛ دوباره تلاش کن.', $keyboard, 'HTML'); return true; }
        $paymentId = bin2hex(random_bytes(10));
        // claimPaymentPaid() is the idempotency gate for all payment methods.
        // Insert as unpaid so the wallet path can claim it and fulfil exactly once.
        $pdo->prepare("INSERT INTO payment_report (id_user,id_order,time,price,payment_Status,Payment_Method) VALUES (?,?,?,?, 'Unpaid','wallet')")->execute([$userId, $paymentId, date('Y/m/d H:i:s'), $order['amount']]);
        $pdo->prepare("UPDATE sherlock_panel_orders SET payment_order_id = ? WHERE id_order = ?")->execute([$paymentId, $orderId]);
        if (claimPaymentPaid($paymentId)) DirectPayment($paymentId);
        return true;
    }
    if ($step === 'panel_billing' && in_array($callback, ['panel_bill_hourly', 'panel_bill_monthly'], true)) {
        $draft = ['billing' => $callback === 'panel_bill_hourly' ? 'hourly' : 'monthly', 'groups' => []];
        sherlockPanelDraftSave($pdo, $userId, $draft);
        try { $groups = sherlockPasarGuardGroups(); } catch (Throwable $e) { error_log('Panel group lookup failed: ' . $e->getMessage()); $groups = []; }
        if (!$groups) { sendmessage($userId, 'فهرست گروه‌های پنل دریافت نشد؛ تنظیم API را بررسی کن.', $keyboard, 'HTML'); step('home', $userId); return true; }
        $rows = [];
        foreach ($groups as $g) $rows[] = [['text' => $g['name'] . ' (انتخاب)', 'callback_data' => 'panel_group_' . (int) $g['id']]];
        $rows[] = [['text' => 'ادامه', 'callback_data' => 'panel_groups_done'], ['text' => 'بازگشت', 'callback_data' => 'backuser']];
        sendmessage($userId, 'گروه‌های موردنظر را یکی‌یکی انتخاب کن. فقط همین گروه‌ها در نقش ادمین خریده‌شده مجاز خواهند بود:', json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE), 'HTML');
        step('panel_groups', $userId);
        return true;
    }
    if ($step === 'panel_groups' && preg_match('/^panel_group_(\d+)$/D', $callback, $m)) {
        $draft = sherlockPanelDraftGet($pdo, $userId);
        $id = (int) $m[1]; $groups = array_map('intval', $draft['groups'] ?? []);
        try { $catalog = sherlockPasarGuardGroups(); } catch (Throwable $e) { $catalog = []; }
        $validIds = array_map(static fn($g) => (int) $g['id'], $catalog);
        if (!in_array($id, $validIds, true)) { sendmessage($userId, 'این گروه در فهرست مجاز نیست.', null, 'HTML'); return true; }
        if (in_array($id, $groups, true)) $groups = array_values(array_diff($groups, [$id])); else $groups[] = $id;
        $draft['groups'] = $groups; sherlockPanelDraftSave($pdo, $userId, $draft);
        sendmessage($userId, 'تعداد گروه‌های انتخاب‌شده: ' . count($groups) . '. برای برداشتن انتخاب، دوباره همان دکمه را بزن؛ برای ادامه «ادامه» را انتخاب کن.', null, 'HTML');
        return true;
    }
    if ($step === 'panel_groups' && $callback === 'panel_groups_done') {
        $draft = sherlockPanelDraftGet($pdo, $userId);
        if (empty($draft['groups'])) { sendmessage($userId, 'حداقل یک گروه انتخاب کن.', null, 'HTML'); return true; }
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
        $price = sherlockPanelQuote((int) $draft['quota_gb'], (int) $draft['duration'], (string) $draft['billing']);
        $draft['price'] = $price; sherlockPanelDraftSave($pdo, $userId, $draft);
        $orderId = bin2hex(random_bytes(10));
        $pdo->prepare("INSERT INTO sherlock_panel_orders (id_order,user_id,panel_username,encrypted_password,billing,group_ids,quota_gb,duration,amount,status) VALUES (?,?,?,?,?,?,?,?,?,'unpaid')")
            ->execute([$orderId, $userId, $draft['username'], $draft['password'], $draft['billing'], json_encode($draft['groups']), $draft['quota_gb'], $draft['duration'], $price]);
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

