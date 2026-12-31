<?php
// Telegram supports three button styles. Omitting style gives the native background.
function sherlockButtonStyle(array $button): array
{
    $callback = (string)($button['callback_data'] ?? '');
    if ($callback === 'sdname:random') {
        unset($button['style']);
        return $button;
    }
    if (isset($button['style']) && in_array($button['style'], ['primary','success','danger'], true)) {
        return $button;
    }
    $label = (string)($button['text'] ?? '');
    $value = $callback . ' ' . $label;
    if (preg_match('/delete|remove|reject|block|cancel|حذف|رد فیش|مسدود|لغو|پاک کردن|удал|删除/iu', $value)) {
        $button['style'] = 'danger';
    } elseif (preg_match('/confirm|approve|pay|buy|success|تأیید|تایید|خرید|پرداخت|ثبت|подтверд|购买/iu', $value)) {
        $button['style'] = 'success';
    } else {
        $button['style'] = 'primary';
    }
    return $button;
}

function sherlockStyleMarkup($markup, bool $strip = false)
{
    $encoded = is_string($markup);
    $data = $encoded ? json_decode($markup, true) : $markup;
    if (!is_array($data)) return $markup;
    $changed = false;
    foreach (['keyboard','inline_keyboard'] as $key) {
        if (!isset($data[$key]) || !is_array($data[$key])) continue;
        foreach ($data[$key] as &$row) {
            if (!is_array($row)) continue;
            foreach ($row as &$button) {
                if ($key==='keyboard' && is_string($button)) $button=['text'=>$button];
                if (!is_array($button) || !isset($button['text'])) continue;
                if ($strip) unset($button['style']);
                else $button = sherlockButtonStyle($button);
                $changed = true;
            }
            unset($button);
        }
        unset($row);
    }
    if (!$changed) return $markup;
    return $encoded ? (json_encode($data, JSON_UNESCAPED_UNICODE) ?: $markup) : $data;
}

function sherlockUsernameKeyboard(string $backText, string $lang = 'fa'): string
{
    $labels = ['fa'=>'🎲 نام تصادفی', 'en'=>'🎲 Random username', 'ru'=>'🎲 Случайное имя', 'zh'=>'🎲 随机用户名'];
    return json_encode(['inline_keyboard'=>[
        [['text'=>$labels[$lang] ?? $labels['en'], 'callback_data'=>'sdname:random']],
        [['text'=>$backText, 'callback_data'=>'backuser']],
    ]], JSON_UNESCAPED_UNICODE);
}
