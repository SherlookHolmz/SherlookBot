<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../lib/telegram_ui.php';
function expect010($condition,$message) {
    if (!$condition) throw new RuntimeException($message);
}
$markup=json_encode(['inline_keyboard'=>[
    [['text'=>'تأیید پرداخت','callback_data'=>'confirm']],
    [['text'=>'حذف','callback_data'=>'delete']],
    [['text'=>'نام تصادفی','callback_data'=>'sdname:random']],
]]);
$styled=json_decode(sherlockStyleMarkup($markup),true)['inline_keyboard'];
expect010($styled[0][0]['style']==='success','Confirmation style');
expect010($styled[1][0]['style']==='danger','Deletion style');
expect010(!isset($styled[2][0]['style']),'Random button should use native background');
$plain=json_decode(sherlockStyleMarkup(json_encode(['inline_keyboard'=>$styled]),true),true);
expect010(!isset($plain['inline_keyboard'][0][0]['style']),'Style fallback');
$reply=json_decode(sherlockStyleMarkup('{"keyboard":[["Menu"]]}'),true);
expect010($reply['keyboard'][0][0]['style']==='primary','Reply keyboard style');
$name=json_decode(sherlockUsernameKeyboard('بازگشت','en'),true);
expect010($name['inline_keyboard'][0][0]['callback_data']==='sdname:random','Random callback');
echo "Update UI tests passed.\n";
